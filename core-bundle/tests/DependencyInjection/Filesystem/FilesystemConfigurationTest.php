<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\DependencyInjection\Filesystem;

use Contao\CoreBundle\Asset\Package\VirtualFilesystemStoragePackage;
use Contao\CoreBundle\DependencyInjection\Filesystem\FilesystemConfiguration;
use Contao\CoreBundle\Filesystem\Dbafs\Dbafs;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsManager;
use Contao\CoreBundle\Filesystem\Dbafs\Hashing\HashGenerator;
use Contao\CoreBundle\Filesystem\MountManager;
use Contao\CoreBundle\Filesystem\VirtualFilesystem;
use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;
use Contao\CoreBundle\Tests\TestCase;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\FlysystemBundle\Adapter\Builder\AdapterDefinitionBuilderInterface;
use League\FlysystemBundle\Adapter\Builder\LocalAdapterDefinitionBuilder;
use League\FlysystemBundle\DependencyInjection\FlysystemExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

class FilesystemConfigurationTest extends TestCase
{
    public function testGetContainer(): void
    {
        $container = $this->createStub(ContainerBuilder::class);
        $config = new FilesystemConfiguration($container);

        $this->assertSame($container, $config->getContainer());
    }

    #[DataProvider('provideReadOnlyValues')]
    public function testAddVirtualFilesystem(bool $readOnly): void
    {
        $container = $this->getContainerBuilder();

        $config = new FilesystemConfiguration($container);
        $definition = $config->addVirtualFilesystem('foo', 'some/prefix', $readOnly);

        $this->assertTrue($container->hasDefinition('contao.filesystem.virtual.foo'));
        $this->assertTrue($container->hasAlias(VirtualFilesystemInterface::class.' $fooStorage'));

        $this->assertSame($definition, $container->getDefinition('contao.filesystem.virtual.foo'));
        $this->assertSame(VirtualFilesystem::class, $definition->getClass());
        $this->assertSame('contao.filesystem.virtual_factory', (string) $definition->getFactory()[0]);

        $this->assertSame(['some/prefix', $readOnly], $definition->getArguments());
        $this->assertTrue($definition->hasTag('contao.virtual_filesystem'));
        $this->assertSame([['name' => 'foo', 'prefix' => 'some/prefix', 'identity' => 'foo']], $definition->getTag('contao.virtual_filesystem'));
    }

    public static function provideReadOnlyValues(): iterable
    {
        yield 'protected' => [true];
        yield 'accessible' => [false];
    }

    public function testViewDoesNotInheritTheReadOnlyFlag(): void
    {
        $config = new FilesystemConfiguration($this->getContainerBuilder());
        $config->addVirtualFilesystem(identity: 'archive', prefix: 'files/archive', readonly: true);

        $view = $config->addVirtualFilesystemView('archive#editor', 'archive');

        $this->assertSame(['files/archive', false], $view->getArguments());
    }

    public function testRejectsViewsOfUnknownFilesystems(): void
    {
        $config = new FilesystemConfiguration($this->getContainerBuilder());

        $this->expectException(InvalidConfigurationException::class);

        $config->addVirtualFilesystemView('photos#readonly', 'photos', readonly: true);
    }

    public function testDisallowsAddingAnotherVirtualFilesystemWithTheSameName(): void
    {
        $config = new FilesystemConfiguration($this->getContainerBuilder());
        $config->addVirtualFilesystem('foo', 'bar');

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('A virtual filesystem with the name "foo" is already defined.');

        $config->addVirtualFilesystem('foo', 'bar');
    }

    #[DataProvider('provideInvalidVirtualFilesystemNames')]
    public function testRejectsInvalidVirtualFilesystemNames(string $name): void
    {
        $config = new FilesystemConfiguration($this->getContainerBuilder());

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('must be non-empty and must not contain "/"');

        $config->addVirtualFilesystem($name, 'files');
    }

    public static function provideInvalidVirtualFilesystemNames(): iterable
    {
        yield 'empty' => [''];
        yield 'slash' => ['files/images'];
    }

    public function testMountNativeAdapter(): void
    {
        $container = $this->getContainerBuilder();

        $flysystemExtension = new FlysystemExtension();
        $flysystemExtension->addAdapterDefinitionBuilder(new LocalAdapterDefinitionBuilder());

        $container->registerExtension($flysystemExtension);

        $config = new FilesystemConfiguration($container);
        $config->mountAdapter('local', ['directory' => '/some/path'], 'path', 'foo');

        $this->assertTrue($container->hasAlias('contao.filesystem.adapter.foo'));
        $this->assertTrue(($alias = $container->getAlias('contao.filesystem.adapter.foo'))->isPublic());

        $adapterDefinition = $container->getDefinition((string) $alias);
        $this->assertSame(LocalFilesystemAdapter::class, $adapterDefinition->getClass());

        $calls = $container->getDefinition('contao.filesystem.mount_manager')->getMethodCalls();

        $this->assertCount(1, $calls);
        $this->assertSame('mount', $calls[0][0]);
        $this->assertSame('contao.filesystem.adapter.foo', (string) $calls[0][1][0]);
        $this->assertSame('path', $calls[0][1][1]);
    }

    public function testMountCustomAdapter(): void
    {
        $container = $this->getContainerBuilder();
        $container->setDefinition('custom_adapter_id', new Definition());

        $config = new FilesystemConfiguration($container);
        $config->mountAdapter('custom_adapter_id', [], 'path', 'foo');

        $this->assertTrue($container->hasAlias('contao.filesystem.adapter.foo'));
        $this->assertFalse($container->getAlias('contao.filesystem.adapter.foo')->isPublic());

        $calls = $container->getDefinition('contao.filesystem.mount_manager')->getMethodCalls();

        $this->assertCount(1, $calls);
        $this->assertSame('mount', $calls[0][0]);
        $this->assertSame('contao.filesystem.adapter.foo', (string) $calls[0][1][0]);
        $this->assertSame('path', $calls[0][1][1]);
    }

    #[DataProvider('provideMountPaths')]
    public function testMountAdapterAutoGeneratesId(string $mountPath, string $expectedId): void
    {
        $container = $this->getContainerBuilder();

        $fooAdapterDefinitionBuilder = $this->createStub(AdapterDefinitionBuilderInterface::class);
        $fooAdapterDefinitionBuilder
            ->method('getName')
            ->willReturn('foo')
        ;
        $fooAdapterDefinitionBuilder
            ->method('createAdapter')
            ->willReturn('flysystem.adapter.foo')
        ;

        $flysystemExtension = new FlysystemExtension();
        $flysystemExtension->addAdapterDefinitionBuilder($fooAdapterDefinitionBuilder);

        $container->registerExtension($flysystemExtension);

        $fooAdapterBuilder = $this->createStub(AdapterDefinitionBuilderInterface::class);
        $fooAdapterBuilder
            ->method('createAdapter')
            ->willReturn('flysystem.adaper.foo')
        ;

        $config = new FilesystemConfiguration($container);

        $this->assertFalse($container->hasAlias($expectedId));

        $config->mountAdapter('foo', [], $mountPath);

        $this->assertTrue($container->hasAlias($expectedId));
    }

    public static function provideMountPaths(): iterable
    {
        yield 'single folder' => [
            'files',
            'contao.filesystem.adapter.files',
        ];

        yield 'nested folder' => [
            'foo/bar/baz',
            'contao.filesystem.adapter.foo_bar_baz',
        ];

        yield 'with special chars' => [
            'some.where/over-the_rainbow',
            'contao.filesystem.adapter.some_where_over_the_rainbow',
        ];
    }

    #[DataProvider('provideFilesystemPaths')]
    public function testMountLocalAdapterNormalizesPath(string $filesystemPath, string $expected): void
    {
        $container = $this->getContainerBuilder([
            'kernel.project_dir' => '/my/site',
            'bar' => 'path/to/bar',
        ]);

        $flysystemExtension = new FlysystemExtension();
        $flysystemExtension->addAdapterDefinitionBuilder(new LocalAdapterDefinitionBuilder());

        $container->registerExtension($flysystemExtension);

        $config = new FilesystemConfiguration($container);
        $config->mountLocalAdapter($filesystemPath, 'mount/path', 'my_adapter');

        $this->assertTrue($container->hasAlias('contao.filesystem.adapter.my_adapter'));

        $adapterDefinition = $container->getDefinition((string) $container->getAlias('contao.filesystem.adapter.my_adapter'));

        $this->assertSame(
            $expected,
            $adapterDefinition->getArgument(0),
            'directory should be set',
        );

        $this->assertSame(
            LocalFilesystemAdapter::SKIP_LINKS,
            $adapterDefinition->getArgument(3),
            'link handling should be set to skip links',
        );
    }

    public static function provideFilesystemPaths(): iterable
    {
        yield 'absolute path' => [
            '/my/site/files',
            '/my/site/files',
        ];

        yield 'relative path' => [
            'foobar',
            '/my/site/foobar',
        ];

        yield 'with placeholders' => [
            'foo/%bar%',
            '/my/site/foo/path/to/bar',
        ];
    }

    public function testRejectsDbafsForViews(): void
    {
        $config = new FilesystemConfiguration($this->getContainerBuilder());
        $config->addVirtualFilesystem('foo');
        $config->addVirtualFilesystemView('readonly', 'foo', readonly: true);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('canonical filesystem "foo"');

        $config->addDefaultDbafs('readonly', 'tl_foo');
    }

    public function testRegisterDbafs(): void
    {
        $container = $this->getContainerBuilder();
        $dbafsDefinition = $this->createStub(Definition::class);

        $config = new FilesystemConfiguration($container);
        $config->addVirtualFilesystem('foo', 'foo/bar');
        $config->registerDbafs($dbafsDefinition, 'foo');

        $calls = $container->getDefinition('contao.filesystem.dbafs_manager')->getMethodCalls();

        $this->assertCount(1, $calls);
        $this->assertSame('register', $calls[0][0]);
        $this->assertSame($dbafsDefinition, $calls[0][1][0]);
        $this->assertSame('foo/bar', $calls[0][1][1]);
        $this->assertSame('contao.filesystem.virtual.foo', (string) $calls[0][1][2]);
    }

    #[DataProvider('provideUseLastModifiedValues')]
    public function testAddDefaultDbafs(bool $useLastModified): void
    {
        $container = $this->getContainerBuilder();

        $config = new FilesystemConfiguration($container);
        $config->addVirtualFilesystem('foo', 'some/prefix');

        $definition = $config->addDefaultDbafs('foo', 'tl_foo', 'xxh32', $useLastModified);

        // Hash generator
        $this->assertTrue($container->hasDefinition('contao.filesystem.hash_generator.foo'));

        $hashGenerator = $container->getDefinition('contao.filesystem.hash_generator.foo');
        $this->assertSame(HashGenerator::class, $hashGenerator->getClass());
        $this->assertSame(['xxh32', $useLastModified], $hashGenerator->getArguments());

        // DBAFS
        $this->assertTrue($container->hasDefinition('contao.filesystem.dbafs.foo'));

        $dbafs = $container->getDefinition('contao.filesystem.dbafs.foo');
        $this->assertSame(Dbafs::class, $dbafs->getClass());
        $this->assertSame('contao.filesystem.virtual.foo', (string) $dbafs->getArgument(0));
        $this->assertSame('contao.filesystem.hash_generator.foo', (string) $dbafs->getArgument(1));
        $this->assertSame('tl_foo', $dbafs->getArgument(2));
        $this->assertTrue($definition->hasTag('kernel.reset'));

        // Set last modified
        $this->assertSame(
            ['useLastModified', [$useLastModified]],
            $definition->getMethodCalls()[0],
        );

        // Registered at DbafsManager
        [$method, $arguments] = $container->getDefinition('contao.filesystem.dbafs_manager')->getMethodCalls()[0];

        $this->assertSame('register', $method);
        $this->assertSame($definition, $arguments[0]);
        $this->assertSame('some/prefix', $arguments[1]);
        $this->assertSame('contao.filesystem.virtual.foo', (string) $arguments[2]);
    }

    public static function provideUseLastModifiedValues(): iterable
    {
        yield 'use last modified' => [true];
        yield 'do not use last modified' => [false];
    }

    public function testAddDefaultDbafsFailsIfVirtualFilesystemDoesNotExist(): void
    {
        $container = $this->getContainerBuilder();
        $config = new FilesystemConfiguration($container);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('A virtual filesystem with the name "foo" does not exist.');

        $config->addDefaultDbafs('foo', 'tl_foo');
    }

    public function testAddAssetPackage(): void
    {
        $container = $this->getContainerBuilder();

        $config = new FilesystemConfiguration($container);
        $config->addVirtualFilesystem('foo', 'some/prefix');

        $definition = $config->addAssetPackage('foo');
        $this->assertTrue($container->hasDefinition('contao.assets.package.vfs.foo'));

        $package = $container->getDefinition('contao.assets.package.vfs.foo');
        $this->assertSame(VirtualFilesystemStoragePackage::class, $package->getClass());
        $this->assertSame('contao.filesystem.virtual.foo', (string) $package->getArgument(0));
        $this->assertTrue($definition->hasTag('assets.package'));
        $this->assertSame('contao_vfs.foo', $definition->getTag('assets.package')[0]['package']);
    }

    private function getContainerBuilder(array $parameters = []): ContainerBuilder
    {
        $container = new ContainerBuilder(new ParameterBag($parameters));
        $container->setDefinition('contao.filesystem.mount_manager', new Definition(MountManager::class));
        $container->setDefinition('contao.filesystem.dbafs_manager', new Definition(DbafsManager::class));

        return $container;
    }
}
