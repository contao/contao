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
use Contao\CoreBundle\Filesystem\MetadataValidatorInterface;
use Contao\CoreBundle\Filesystem\MountManager;
use Contao\CoreBundle\Filesystem\VirtualFilesystem;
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
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class FilesStorageProviderTest extends AbstractProviderTestCase
{
    public function testSupports(): void
    {
        $provider = new FilesStorageProvider(
            $this->createStub(VirtualFilesystem::class),
            $this->createStub(Security::class),
            $this->createStub(Studio::class),
            $this->createStub(RouterInterface::class),
            $this->createStub(TranslatorInterface::class),
            'files',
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
            new MountManager($this->createStub(FileDownloadHelper::class))->mount($adapter),
            $this->createStub(DbafsManager::class),
            $this->createStub(MetadataValidatorInterface::class),
        );

        $provider = new FilesStorageProvider(
            $filesystem,
            $this->createStub(Security::class),
            $this->createStub(Studio::class),
            $this->createStub(RouterInterface::class),
            $this->createStub(TranslatorInterface::class),
            'files',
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

        $dbafsManager = new DbafsManager($this->createStub(EventDispatcherInterface::class));
        $dbafsManager->register($dbafs, '');

        $filesystem = new VirtualFilesystem(
            $this->createStub(MountManager::class),
            $dbafsManager,
            $this->createStub(MetadataValidatorInterface::class),
        );

        $provider = new FilesStorageProvider(
            $filesystem,
            $this->createStub(Security::class),
            $this->createStub(Studio::class),
            $this->createStub(RouterInterface::class),
            $this->createStub(TranslatorInterface::class),
            'files',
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

        $dbafsManager = new DbafsManager($this->createStub(EventDispatcherInterface::class));
        $dbafsManager->register($dbafs, '');

        $filesystem = new VirtualFilesystem(
            $this->createStub(MountManager::class),
            $dbafsManager,
            $this->createStub(MetadataValidatorInterface::class),
        );

        $provider = new FilesStorageProvider(
            $filesystem,
            $this->createStub(Security::class),
            $this->createStub(Studio::class),
            $this->createStub(RouterInterface::class),
            $this->createStub(TranslatorInterface::class),
            'files',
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
        $method = new \ReflectionMethod(Security::class, 'isGranted');

        // Backwards compatibility with symfony/security-core <7.3
        if (2 === $method->getNumberOfParameters()) {
            $returnMap = [
                [$user, ContaoCorePermissions::USER_CAN_ACCESS_PATH, 'files/foo', true],
                [$user, ContaoCorePermissions::USER_CAN_ACCESS_PATH, 'files/bar', false],
            ];
        } else {
            $returnMap = [
                [$user, ContaoCorePermissions::USER_CAN_ACCESS_PATH, 'files/foo', null, true],
                [$user, ContaoCorePermissions::USER_CAN_ACCESS_PATH, 'files/bar', null, false],
            ];
        }

        $security = $this->createStub(Security::class);
        $security
            ->method('isGrantedForUser')
            ->willReturnMap($returnMap)
        ;

        $provider = new FilesStorageProvider(
            $this->createStub(VirtualFilesystem::class),
            $security,
            $this->createStub(Studio::class),
            $this->createStub(RouterInterface::class),
            $this->createStub(TranslatorInterface::class),
            'files',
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
            $this->createStub(VirtualFilesystem::class),
            $this->createStub(Security::class),
            $this->createStub(Studio::class),
            $this->createStub(RouterInterface::class),
            $translator,
            'files',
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
            $this->createStub(VirtualFilesystem::class),
            $this->createStub(Security::class),
            $this->createStub(Studio::class),
            $this->createStub(RouterInterface::class),
            $this->createStub(TranslatorInterface::class),
            'files',
        );

        $this->assertSame($expected, $provider->getFacetLabelForTag($tag));
    }
}
