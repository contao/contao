<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\DependencyInjection\Compiler;

use Contao\CoreBundle\DependencyInjection\Compiler\ConfigureFilesystemPass;
use Contao\CoreBundle\DependencyInjection\Filesystem\FilesystemConfiguration;
use Contao\CoreBundle\Filesystem\FileDownloadHelper;
use Contao\CoreBundle\Filesystem\MountManager;
use Contao\CoreBundle\Filesystem\PublicUri\SymlinkedLocalFilesProvider;
use Contao\CoreBundle\Filesystem\VirtualFilesystemRegistry;
use Contao\CoreBundle\Fixtures\Filesystem\FilesystemConfiguringExtension;
use Contao\CoreBundle\Tests\TestCase;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\FlysystemBundle\Adapter\Builder\LocalAdapterDefinitionBuilder;
use League\FlysystemBundle\DependencyInjection\FlysystemExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Cmf\Component\Routing\ChainRouter;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Process\Process;

class ConfigureFilesystemPassTest extends TestCase
{
    private false|string $cwdBackup = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cwdBackup = getcwd();
    }

    protected function tearDown(): void
    {
        chdir($this->cwdBackup);

        parent::tearDown();
    }

    public function testCallsExtensionsToConfigureTheFilesystem(): void
    {
        $container = $this->createStub(ContainerBuilder::class);
        $container
            ->method('getParameterBag')
            ->willReturn(new ParameterBag([
                'kernel.project_dir' => $this->getTempDir(),
                'contao.upload_path' => '',
            ]))
        ;

        $configureFilesystemExtensions = [];

        for ($i = 0; $i < 2; ++$i) {
            $extension = $this->getMockBuilder(FilesystemConfiguringExtension::class)->getMock();
            $extension
                ->expects($this->once())
                ->method('configureFilesystem')
                ->with($this->callback(
                    function (FilesystemConfiguration $config) use ($container): bool {
                        $this->assertSame($container, $config->getContainer());

                        return true;
                    },
                ))
            ;

            $configureFilesystemExtensions[] = $extension;
        }

        $regularExtension = $this->createStub(ExtensionInterface::class);

        $container
            ->method('getExtensions')
            ->willReturn([
                'foo' => $configureFilesystemExtensions[0],
                'bar' => $regularExtension,
                'baz' => $configureFilesystemExtensions[1],
            ])
        ;

        new ConfigureFilesystemPass()->process($container);
    }

    #[DataProvider('provideSymlinks')]
    public function testCreatesMountsForSymlinks(string $target, string $link): void
    {
        $tempDir = $this->getTempDir();
        $target = str_replace('<root>', $tempDir, $target);

        // Setup directories with symlink
        $filesystem = new Filesystem();
        $filesystem->mkdir(Path::join($tempDir, 'files'));
        $filesystem->dumpFile($dummyFile = Path::join($tempDir, 'vendor/foo/dummy.txt'), 'dummy');

        $this->createSymlink($target, $link, Path::join($tempDir, 'files'));
        $this->createSymlink($dummyFile, 'dummy.txt', Path::join($tempDir, 'files')); // should get ignored

        $container = new ContainerBuilder(
            new ParameterBag([
                'kernel.project_dir' => $tempDir,
                'contao.upload_path' => 'files',
            ]),
        );

        $flysystemExtension = new FlysystemExtension();
        $flysystemExtension->addAdapterDefinitionBuilder(new LocalAdapterDefinitionBuilder());

        $container->registerExtension($flysystemExtension);

        $registry = new Definition(VirtualFilesystemRegistry::class, [new Reference('service_container'), []]);

        $container->setDefinition(
            'contao.filesystem.file_download_helper',
            new Definition(FileDownloadHelper::class)
                ->setArguments([
                    new Definition(UriSigner::class)->setArguments(['super-secret']),
                    new Definition(ChainRouter::class),
                    new Definition(Security::class)->setArguments([$container]),
                    new Reference('contao.filesystem.mount_manager'),
                    $registry,
                ])
                ->setLazy(true),
        );
        $container
            ->setDefinition(
                $mountManagerId = 'contao.filesystem.mount_manager',
                $mountManagerDefinition = new Definition(MountManager::class, [new Reference('contao.filesystem.file_download_helper'), $registry]),
            )
            ->setPublic(true)
        ;

        $container->setDefinition(
            'contao.filesystem.public_uri.symlinked_local_files_provider',
            $publicUriProviderDefinition = new Definition(SymlinkedLocalFilesProvider::class),
        );

        new ConfigureFilesystemPass()->process($container);

        $methodCalls = $mountManagerDefinition->getMethodCalls();

        $this->assertCount(1, $methodCalls);
        $this->assertSame('mount', $methodCalls[0][0]);

        [$reference, $mountPath] = $methodCalls[0][1];

        $this->assertInstanceOf(Reference::class, $reference);
        $this->assertSame('files/foo', Path::normalize($mountPath));

        $adapter = $container->get((string) $reference);

        $this->assertInstanceOf(LocalFilesystemAdapter::class, $adapter);
        $this->assertSame('dummy', $adapter->read('dummy.txt'));

        $container->compile();

        $mountManager = $container->get($mountManagerId);

        $this->assertSame('dummy', $mountManager->read('files/foo/dummy.txt'));

        $methodCallsOnPublicUriProvider = $publicUriProviderDefinition->getMethodCalls();
        $this->assertCount(1, $methodCallsOnPublicUriProvider);
        $this->assertSame('registerAdapter', $methodCallsOnPublicUriProvider[0][0]);
        $this->assertSame('contao.filesystem.adapter.files_foo', (string) $methodCallsOnPublicUriProvider[0][1][0]);
        $this->assertSame('files/foo', $methodCallsOnPublicUriProvider[0][1][1]);

        // Cleanup
        $filesystem->remove(Path::join($tempDir, 'files'));
        $filesystem->remove(Path::join($tempDir, 'vendor'));
    }

    public static function provideSymlinks(): iterable
    {
        yield 'absolute symlink' => [
            '<root>/vendor/foo',
            'foo',
        ];

        yield 'symlink relative to the files directory' => [
            '../vendor/foo',
            'foo',
        ];
    }

    public function testDoNotMountUploadFolderIfSymlink(): void
    {
        $tempDir = $this->getTempDir();
        $releaseFolder = Path::join($tempDir, 'release');
        $sharedFolder = Path::join($tempDir, 'shared');

        // Setup directories with symlink
        $filesystem = new Filesystem();
        $filesystem->mkdir($releaseFolder);
        $filesystem->mkdir(Path::join($sharedFolder, 'files'));
        $filesystem->dumpFile(Path::join($sharedFolder, 'files/foo/dummy.txt'), 'dummy');

        $this->createSymlink(Path::join($sharedFolder, 'files'), 'files', $releaseFolder);

        $container = new ContainerBuilder(
            new ParameterBag([
                'kernel.project_dir' => $releaseFolder,
                'contao.upload_path' => 'files',
            ]),
        );
        $container
            ->setDefinition(
                'contao.filesystem.mount_manager',
                $mountManagerDefinition = new Definition(MountManager::class),
            )
            ->setPublic(true)
        ;

        $container->setDefinition(
            'contao.filesystem.public_uri.symlinked_local_files_provider',
            new Definition(SymlinkedLocalFilesProvider::class),
        );

        new ConfigureFilesystemPass()->process($container);

        $methodCalls = $mountManagerDefinition->getMethodCalls();

        $this->assertTrue($filesystem->exists(Path::join($releaseFolder, 'files/foo/dummy.txt'))); // the symlink works correctly
        $this->assertCount(0, $methodCalls);

        // Cleanup
        $filesystem->remove($releaseFolder);
        $filesystem->remove($sharedFolder);
    }

    private function createSymlink(string $target, string $link, string $cwd): void
    {
        if ('\\' === \DIRECTORY_SEPARATOR) {
            $target = str_replace('/', '\\', $target);
            $link = str_replace('/', '\\', $link);

            $isDirectory = !str_ends_with($target, '.txt');
            $command = \sprintf('mklink%s "${:link}" "${:target}"', $isDirectory ? ' /d' : '');

            Process::fromShellCommandline($command, $cwd)->mustRun(null, ['link' => $link, 'target' => $target]);
        } else {
            chdir($cwd);
            symlink($target, $link);
        }
    }
}
