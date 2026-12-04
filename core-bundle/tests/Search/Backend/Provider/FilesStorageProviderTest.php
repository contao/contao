<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Search\Backend\Provider;

use Contao\BackendUser;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsInterface;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsManager;
use Contao\CoreBundle\Filesystem\FileDownloadHelper;
use Contao\CoreBundle\Filesystem\FilesystemItem;
use Contao\CoreBundle\Filesystem\MountManager;
use Contao\CoreBundle\Filesystem\PermissionCheckingVirtualFilesystemFactory;
use Contao\CoreBundle\Filesystem\VirtualFilesystem;
use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;
use Contao\CoreBundle\Filesystem\VirtualFilesystemRegistry;
use Contao\CoreBundle\Image\Studio\Studio;
use Contao\CoreBundle\Search\Backend\Document;
use Contao\CoreBundle\Search\Backend\GroupedDocumentIds;
use Contao\CoreBundle\Search\Backend\Provider\FilesStorageProvider;
use Contao\CoreBundle\Search\Backend\ReindexConfig;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use League\Flysystem\Config;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class FilesStorageProviderTest extends AbstractProviderTestCase
{
    public function testSupports(): void
    {
        $provider = new FilesStorageProvider(
            $this->createStub(VirtualFilesystemRegistry::class),
            $this->createStub(PermissionCheckingVirtualFilesystemFactory::class),
            $this->createStub(Studio::class),
            $this->createStub(RouterInterface::class),
            $this->createStub(TranslatorInterface::class),
            'documents',
        );

        $this->assertTrue($provider->supportsType(FilesStorageProvider::TYPE));
        $this->assertFalse($provider->supportsType('foobar'));
    }

    public function testUpdateIndex(): void
    {
        $adapter = new InMemoryFilesystemAdapter();
        $adapter->createDirectory('foo', new Config());
        $adapter->write('foo/bar.jpg', '…', new Config());

        $filesystem = new VirtualFilesystem(
            new MountManager($this->createStub(FileDownloadHelper::class), $this->createStub(VirtualFilesystemRegistry::class))->mount($adapter),
            $this->createStub(DbafsManager::class),
            'test',
            '',
        );

        $provider = new FilesStorageProvider(
            $this->createRegistry($filesystem),
            $this->createStub(PermissionCheckingVirtualFilesystemFactory::class),
            $this->createStub(Studio::class),
            $this->createStub(RouterInterface::class),
            $this->createStub(TranslatorInterface::class),
            'documents',
        );

        $documents = iterator_to_array($provider->updateIndex(new ReindexConfig()));

        $this->assertCount(1, $documents);

        /** @var Document $document */
        $document = $documents[0];

        $this->assertSame('foo/bar.jpg', $document->getId());
        $this->assertSame(FilesStorageProvider::TYPE, $document->getType());
        $this->assertSame('bar.jpg', $document->getSearchableContent());
        $this->assertSame(['extension:jpg'], $document->getTags());
        $this->assertSame(['path' => 'foo/bar.jpg'], $document->getMetadata());
    }

    public function testUpdateIndexSince(): void
    {
        $dbafs = $this->createStub(DbafsInterface::class);
        $dbafs
            ->method('getRecords')
            ->willReturnMap([[
                '',
                true,
                new \ArrayIterator([
                    new FilesystemItem(true, 'foo', 3600),
                    new FilesystemItem(true, 'bar', 3601),
                    new FilesystemItem(true, 'baz', 0),
                ]),
            ]])
        ;

        $dbafsManager = new DbafsManager(
            $this->createStub(EventDispatcherInterface::class),
            $this->createConfiguredStub(VirtualFilesystemRegistry::class, ['getPrefix' => '']),
        );
        $dbafsManager->register($dbafs, 'root');

        $filesystem = new VirtualFilesystem(
            $this->createStub(MountManager::class),
            $dbafsManager,
            'test',
            '',
        );

        $provider = new FilesStorageProvider(
            $this->createRegistry($filesystem),
            $this->createStub(PermissionCheckingVirtualFilesystemFactory::class),
            $this->createStub(Studio::class),
            $this->createStub(RouterInterface::class),
            $this->createStub(TranslatorInterface::class),
            'documents',
        );

        $since = new \DateTimeImmutable('1970-01-01 01:00:00+00:00');
        $documents = iterator_to_array($provider->updateIndex(new ReindexConfig()->limitToDocumentsNewerThan($since)));

        $this->assertCount(1, $documents);

        /** @var Document $document */
        $document = $documents[0];

        $this->assertSame('bar', $document->getId());
    }

    public function testLimitToDocumentIds(): void
    {
        $dbafs = $this->createStub(DbafsInterface::class);
        $dbafs
            ->method('getRecords')
            ->willReturnMap([[
                '',
                true,
                new \ArrayIterator([
                    new FilesystemItem(true, 'foo', 3600),
                    new FilesystemItem(true, 'bar', 3601),
                    new FilesystemItem(true, 'baz', 0),
                ]),
            ]])
        ;

        $dbafsManager = new DbafsManager(
            $this->createStub(EventDispatcherInterface::class),
            $this->createConfiguredStub(VirtualFilesystemRegistry::class, ['getPrefix' => '']),
        );
        $dbafsManager->register($dbafs, 'root');

        $filesystem = new VirtualFilesystem(
            $this->createStub(MountManager::class),
            $dbafsManager,
            'test',
            '',
        );

        $provider = new FilesStorageProvider(
            $this->createRegistry($filesystem),
            $this->createStub(PermissionCheckingVirtualFilesystemFactory::class),
            $this->createStub(Studio::class),
            $this->createStub(RouterInterface::class),
            $this->createStub(TranslatorInterface::class),
            'documents',
        );

        $documents = iterator_to_array($provider->updateIndex(new ReindexConfig()->limitToDocumentIds(new GroupedDocumentIds([FilesStorageProvider::TYPE => ['bar']]))));

        $this->assertCount(1, $documents);

        /** @var Document $document */
        $document = $documents[0];

        $this->assertSame('bar', $document->getId());
    }

    public function testIsHitGranted(): void
    {
        $user = $this->createClassWithPropertiesStub(BackendUser::class);

        $security = $this->createStub(Security::class);
        $security
            ->method('isGrantedForUser')
            ->willReturnCallback(static fn ($checkedUser, $permission, $path) => $user === $checkedUser && ContaoCorePermissions::USER_CAN_ACCESS_PATH === $permission && 'uploads/foo' === $path)
        ;

        $filesystem = $this->createStub(VirtualFilesystemInterface::class);
        $registry = $this->createRegistry($filesystem);

        $provider = new FilesStorageProvider(
            $registry,
            new PermissionCheckingVirtualFilesystemFactory($registry, $security),
            $this->createStub(Studio::class),
            $this->createStub(RouterInterface::class),
            $this->createStub(TranslatorInterface::class),
            'documents',
        );

        $allowedDocument = new Document('', '', '')->withMetadata(['path' => 'foo']);
        $disallowedDocument = new Document('', '', '')->withMetadata(['path' => 'bar']);

        $this->assertTrue($provider->isDocumentGranted($user, $allowedDocument));
        $this->assertFalse($provider->isDocumentGranted($user, $disallowedDocument));
    }

    public function testConvertTypeToVisibleType(): void
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator
            ->expects($this->once())
            ->method('trans')
            ->with('MSC.file', [], 'contao_default')
            ->willReturn('foobar')
        ;

        $provider = new FilesStorageProvider(
            $this->createStub(VirtualFilesystemRegistry::class),
            $this->createStub(PermissionCheckingVirtualFilesystemFactory::class),
            $this->createStub(Studio::class),
            $this->createStub(RouterInterface::class),
            $translator,
            'documents',
        );

        $this->assertSame('foobar', $provider->convertTypeToVisibleType('type'));
    }

    public static function getFacetLabelForTagProvider(): iterable
    {
        yield 'no prefix' => ['pdf', 'pdf'];
        yield 'strip extension prefix' => ['extension:foobar', 'foobar'];
    }

    #[DataProvider('getFacetLabelForTagProvider')]
    public function testGetFacetLabelForTag(string $tag, string $expected): void
    {
        $provider = new FilesStorageProvider(
            $this->createStub(VirtualFilesystemRegistry::class),
            $this->createStub(PermissionCheckingVirtualFilesystemFactory::class),
            $this->createStub(Studio::class),
            $this->createStub(RouterInterface::class),
            $this->createStub(TranslatorInterface::class),
            'documents',
        );

        $this->assertSame($expected, $provider->getFacetLabelForTag($tag));
    }

    private function createRegistry(VirtualFilesystemInterface $storage): VirtualFilesystemRegistry
    {
        return new VirtualFilesystemRegistry(new ServiceLocator(['documents' => static fn () => $storage]), ['documents' => ['prefix' => 'uploads']]);
    }
}
