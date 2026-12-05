<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Filesystem\Dbafs;

use Contao\CoreBundle\Filesystem\Dbafs\ChangeSet\ChangeSet;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsChangeEvent;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsInterface;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsManager;
use Contao\CoreBundle\Filesystem\Dbafs\UnableToResolveUuidException;
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Filesystem\FilesystemItem;
use Contao\CoreBundle\Filesystem\VirtualFilesystemRegistry;
use Contao\CoreBundle\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Uuid;

class DbafsManagerTest extends TestCase
{
    public function testRegisterAndMatchDbafs(): void
    {
        $manager = $this->getDbafsManager();

        $manager->register(
            $this->getDbafsWithProperties(DbafsInterface::FEATURE_LAST_MODIFIED),
            'foo',
        );

        $manager->register(
            $this->getDbafsWithProperties(DbafsInterface::FEATURE_LAST_MODIFIED | DbafsInterface::FEATURE_FILE_SIZE),
            'foo-bar',
        );

        $manager->register(
            $this->getDbafsWithProperties(DbafsInterface::FEATURES_NONE),
            'baz',
        );

        $this->assertTrue($manager->match('foo'));
        $this->assertTrue($manager->match('foo/foo.file'));
        $this->assertTrue($manager->match('foo/bar'));
        $this->assertTrue($manager->match('foo/bar/some/bar.file'));
        $this->assertTrue($manager->match('baz/*'));

        $this->assertFalse($manager->match('foobar'));
        $this->assertFalse($manager->match('baz/../foobar'));
    }

    #[DataProvider('provideInvalidConfigurations')]
    public function testValidatesTransitiveProperties(array $paths, string $exception): void
    {
        $manager = $this->getDbafsManager();

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage($exception);

        foreach ($paths as $path => $featureFlags) {
            $dbafsItem = $this->getDbafsWithProperties($featureFlags);
            $manager->register($dbafsItem, '' === $path ? 'root' : str_replace('/', '-', $path));
        }
    }

    public static function provideInvalidConfigurations(): iterable
    {
        yield 'more specific one which does not support last modified should be reported' => [
            [
                'files' => DbafsInterface::FEATURE_LAST_MODIFIED | DbafsInterface::FEATURE_FILE_SIZE,
                'files/media' => DbafsInterface::FEATURES_NONE,
            ],
            'The transitive feature(s) "last modified" and "file size" must be supported for any DBAFS with a path prefix "files/media", because they are also supported for "files".',
        ];

        yield 'should ignore valid configurations in between' => [
            [
                'abc' => DbafsInterface::FEATURE_FILE_SIZE,
                'files' => DbafsInterface::FEATURE_FILE_SIZE | DbafsInterface::FEATURE_MIME_TYPE,
                'abc/def' => DbafsInterface::FEATURE_LAST_MODIFIED | DbafsInterface::FEATURE_FILE_SIZE | DbafsInterface::FEATURE_MIME_TYPE,
                'files/media' => DbafsInterface::FEATURE_MIME_TYPE,
            ],
            'The transitive feature(s) "file size" must be supported for any DBAFS with a path prefix "files/media", because they are also supported for "files".',
        ];

        yield 'make sure nested folders work as well' => [
            [
                'foo' => DbafsInterface::FEATURE_MIME_TYPE,
                'foo/bar/baz' => DbafsInterface::FEATURE_LAST_MODIFIED | DbafsInterface::FEATURE_FILE_SIZE,
            ],
            'The transitive feature(s) "mime type" must be supported for any DBAFS with a path prefix "foo/bar/baz", because they are also supported for "foo".',
        ];

        yield 'adding a less specific one that covers more than the children should be reported' => [
            [
                'foo/bar' => DbafsInterface::FEATURE_FILE_SIZE | DbafsInterface::FEATURE_MIME_TYPE,
                '' => DbafsInterface::FEATURE_LAST_MODIFIED | DbafsInterface::FEATURE_FILE_SIZE | DbafsInterface::FEATURE_MIME_TYPE,
            ],
            'The transitive feature(s) "last modified" must be supported for any DBAFS with a path prefix "foo/bar", because they are also supported for "".',
        ];
    }

    public function testResolveUuid(): void
    {
        $uuid1 = Uuid::v1();
        $uuid2 = Uuid::v1();
        $uuid3 = Uuid::v1();

        $manager = $this->getDbafsManager();

        $manager->register(
            $this->getDbafsCoveringUuids([
                'a' => $uuid1,
                'bar/b' => $uuid2,
            ]),
            'foo',
        );

        $manager->register(
            $this->getDbafsCoveringUuids([
                'c' => $uuid3,
            ]),
            'other',
        );

        // Resolve without constraining to prefix
        $this->assertSame('foo/a', $manager->resolveUuid($uuid1));
        $this->assertSame('foo/bar/b', $manager->resolveUuid($uuid2));
        $this->assertSame('other/c', $manager->resolveUuid($uuid3));

        // Resolve with constraining to prefix
        $this->assertSame('a', $manager->resolveUuid($uuid1, 'foo'));
        $this->assertSame('bar/b', $manager->resolveUuid($uuid2, 'foo'));
        $this->assertSame('c', $manager->resolveUuid($uuid3, 'other'));

        // Nothing should be found outside the constrained scope
        $this->expectException(UnableToResolveUuidException::class);

        $manager->resolveUuid($uuid3, 'foo');
    }

    public function testHasResource(): void
    {
        $dbafs = $this->createStub(DbafsInterface::class);
        $dbafs
            ->method('getRecord')
            ->willReturnCallback(
                static function (string $path): FilesystemItem|null {
                    $resources = [
                        'bar/baz' => false,
                        'bar.file' => true,
                    ];

                    if (null !== ($type = $resources[$path] ?? null)) {
                        return new FilesystemItem($type, $path);
                    }

                    return null;
                },
            )
        ;

        $manager = $this->getDbafsManager();
        $manager->register($dbafs, 'foo');

        $this->assertTrue($manager->has('foo/bar.file'));
        $this->assertTrue($manager->fileExists('foo/bar.file'));
        $this->assertFalse($manager->directoryExists('foo/bar.file'));

        $this->assertTrue($manager->has('foo/bar/baz'));
        $this->assertFalse($manager->fileExists('foo/bar/baz'));
        $this->assertTrue($manager->directoryExists('foo/bar/baz'));

        $this->assertFalse($manager->has('foo/other'));
        $this->assertFalse($manager->fileExists('foo/other'));
        $this->assertFalse($manager->directoryExists('foo/other'));

        $this->assertFalse($manager->has('foobar'));
        $this->assertFalse($manager->fileExists('foobar'));
        $this->assertFalse($manager->directoryExists('foobar'));
    }

    public function testGetLastModified(): void
    {
        $dbafs1 = $this->getDbafsWithProperties(DbafsInterface::FEATURE_LAST_MODIFIED);
        $dbafs1
            ->method('getRecord')
            ->willReturn(new FilesystemItem(true, 'bar', 123450))
        ;

        $dbafs2 = $this->createMock(DbafsInterface::class);
        $dbafs2
            ->expects($this->never())
            ->method('getRecord')
        ;

        $manager = $this->getDbafsManager();
        $manager->register($dbafs1, 'foo');
        $manager->register($dbafs2, 'root');

        $this->assertSame(123450, $manager->getLastModified('foo/bar'));
        $this->assertNull($manager->getLastModified('other'));
    }

    public function testGetFileSize(): void
    {
        $dbafs1 = $this->getDbafsWithProperties(DbafsInterface::FEATURE_FILE_SIZE);
        $dbafs1
            ->method('getRecord')
            ->willReturn(new FilesystemItem(true, 'bar', 0, 1024))
        ;

        $dbafs2 = $this->createMock(DbafsInterface::class);
        $dbafs2
            ->expects($this->never())
            ->method('getRecord')
        ;

        $manager = $this->getDbafsManager();
        $manager->register($dbafs1, 'foo');
        $manager->register($dbafs2, 'root');

        $this->assertSame(1024, $manager->getFileSize('foo/bar'));
        $this->assertNull($manager->getFileSize('other'));
    }

    public function testGetMimeType(): void
    {
        $dbafs1 = $this->getDbafsWithProperties(DbafsInterface::FEATURE_MIME_TYPE);
        $dbafs1
            ->method('getRecord')
            ->willReturn(new FilesystemItem(true, 'bar', 0, 0, 'image/png'))
        ;

        $dbafs2 = $this->createMock(DbafsInterface::class);
        $dbafs2
            ->expects($this->never())
            ->method('getRecord')
        ;

        $manager = $this->getDbafsManager();
        $manager->register($dbafs1, 'foo');
        $manager->register($dbafs2, 'root');

        $this->assertSame('image/png', $manager->getMimeType('foo/bar'));
        $this->assertNull($manager->getMimeType('other'));
    }

    public function testGetExtraMetadata(): void
    {
        $filesDbafs = $this->getDbafsWithExtraMetadata(
            'media/hilarious-cat.mov',
            new ExtraMetadata([
                'foo' => 'foobar',
                'bar' => 42,
            ]),
        );

        $filesMediaDbafs = $this->getDbafsWithExtraMetadata(
            'hilarious-cat.mov',
            new ExtraMetadata([
                'baz' => true,
            ]),
        );

        $manager = $this->getDbafsManager();
        $manager->register($filesDbafs, 'files');
        $manager->register($filesMediaDbafs, 'files-media');

        $this->assertSame(
            [
                'foo' => 'foobar',
                'bar' => 42,
                'baz' => true,
            ],
            $manager->getExtraMetadata('files/media/hilarious-cat.mov')->all(),
        );
    }

    public function testValidatesExtraMetadata(): void
    {
        $assetsDbafs = $this->getDbafsWithExtraMetadata(
            'images/a.jpg',
            new ExtraMetadata([
                'accessed' => 123,
                'compressed' => true,
                'quality' => 'high',
            ]),
        );

        $assetsImagesDbafs = $this->getDbafsWithExtraMetadata(
            'a.jpg',
            new ExtraMetadata([
                'aspectRatio' => 1.5,
                'quality' => '50',
                'compressed' => true,
            ]),
        );

        $manager = $this->getDbafsManager();
        $manager->register($assetsDbafs, 'assets');
        $manager->register($assetsImagesDbafs, 'assets-images');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The metadata key(s) "quality", "compressed" appeared in more than one matching DBAFS for path "assets/images/a.jpg".');

        $manager->getExtraMetadata('assets/images/a.jpg');
    }

    public function testSetExtraMetadata(): void
    {
        $extraMetadata = new ExtraMetadata(['some' => 'value']);

        $dbafs1 = $this->createMock(DbafsInterface::class);
        $dbafs1
            ->expects($this->once())
            ->method('setExtraMetadata')
            ->with('bar/baz', $extraMetadata)
        ;

        $dbafs2 = $this->createMock(DbafsInterface::class);
        $dbafs2
            ->expects($this->once())
            ->method('setExtraMetadata')
            ->with('baz', $extraMetadata)
            ->willThrowException(new \InvalidArgumentException()) // should be ignored
        ;

        $dbafs3 = $this->createMock(DbafsInterface::class);
        $dbafs3
            ->expects($this->never())
            ->method('setExtraMetadata')
        ;

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher
            ->expects($this->once())
            ->method('dispatch')
            ->with($this->callback(
                function (DbafsChangeEvent $event) {
                    $this->assertSame('foo-files', $event->getFilesystemName());

                    $itemsToUpdate = $event->getChangeSet()->getItemsToUpdate();

                    $this->assertCount(1, $itemsToUpdate);
                    $this->assertSame('bar/baz', $itemsToUpdate[0]->getExistingPath());
                    $this->assertFalse($itemsToUpdate[0]->updatesHash());
                    $this->assertFalse($itemsToUpdate[0]->updatesPath());

                    return true;
                },
            ))
            ->willReturnArgument(0)
        ;

        $manager = $this->getDbafsManager($eventDispatcher);
        $manager->register($dbafs1, 'foo-files');
        $manager->register($dbafs2, 'bar-files');
        $manager->register($dbafs3, 'other');

        $manager->setExtraMetadata('foo/bar/baz', $extraMetadata);
    }

    public function testSetExtraMetadataFailsIfNoResourceExists(): void
    {
        $extraMetadata = new ExtraMetadata(['some' => 'value']);

        $dbafs1 = $this->createMock(DbafsInterface::class);
        $dbafs1
            ->expects($this->once())
            ->method('setExtraMetadata')
            ->with('bar/baz', $extraMetadata)
            ->willThrowException(new \InvalidArgumentException())
        ;

        $dbafs2 = $this->createMock(DbafsInterface::class);
        $dbafs2
            ->expects($this->once())
            ->method('setExtraMetadata')
            ->with('baz', $extraMetadata)
            ->willThrowException(new \InvalidArgumentException())
        ;

        $manager = $this->getDbafsManager();
        $manager->register($dbafs1, 'foo');
        $manager->register($dbafs2, 'foo-bar');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('No resource exists for the given path "foo/bar/baz".');

        $manager->setExtraMetadata('foo/bar/baz', $extraMetadata);
    }

    #[DataProvider('provideListModes')]
    public function testListContents(bool $deep): void
    {
        $dbafs1 = $this->getDbafsListingRecords('bar', ['bar', 'baz', 'bar/file1'], $deep);
        $dbafs2 = $this->getDbafsListingRecords('', ['file1', 'file2'], $deep);

        $manager = $this->getDbafsManager();
        $manager->register($dbafs1, 'foo');
        $manager->register($dbafs2, 'foo-bar');

        $listing = $manager->listContents('foo/bar', $deep);

        $this->assertSame(
            [
                'foo/bar/file1',
                'foo/bar/file2',
                'foo/bar',
                'foo/baz',
            ],
            array_map(\strval(...), iterator_to_array($listing)),
        );
    }

    public static function provideListModes(): iterable
    {
        yield 'shallow' => [false];
        yield 'deep' => [true];
    }

    public function testSync(): void
    {
        $filesDbafs = $this->createMock(DbafsInterface::class);
        $filesDbafs
            ->expects($this->once())
            ->method('sync')
            ->with('foo/*', 'foo/bar/**')
            ->willReturn(new ChangeSet([], [], ['foo/bar/file1' => ChangeSet::TYPE_FILE]))
        ;

        $filesFooBarDbafs = $this->createMock(DbafsInterface::class);
        $filesFooBarDbafs
            ->expects($this->once())
            ->method('sync')
            ->with('**')
            ->willReturn(new ChangeSet([], [], ['file2' => ChangeSet::TYPE_FILE]))
        ;

        $assetsDbafs = $this->createMock(DbafsInterface::class);
        $assetsDbafs
            ->expects($this->never())
            ->method('sync')
        ;

        $manager = $this->getDbafsManager();
        $manager->register($filesDbafs, 'files');
        $manager->register($filesFooBarDbafs, 'files-foo-bar');
        $manager->register($assetsDbafs, 'assets');

        $changeSet = $manager->sync('files/foo/*', 'files/foo/bar/**', 'baz');
        $itemsToDelete = $changeSet->getItemsToDelete();

        $this->assertCount(2, $itemsToDelete);

        $this->assertSame('files/foo/bar/file1', $itemsToDelete[0]->getPath());
        $this->assertTrue($itemsToDelete[0]->isFile());

        $this->assertSame('files/foo/bar/file2', $itemsToDelete[1]->getPath());
        $this->assertTrue($itemsToDelete[1]->isFile());
    }

    public function testSyncAll(): void
    {
        $filesDbafs = $this->createMock(DbafsInterface::class);
        $filesDbafs
            ->expects($this->once())
            ->method('sync')
            ->with()
            ->willReturn(new ChangeSet([], [], ['foo/bar/file1' => ChangeSet::TYPE_FILE]))
        ;

        $filesFooBarDbafs = $this->createMock(DbafsInterface::class);
        $filesFooBarDbafs
            ->expects($this->once())
            ->method('sync')
            ->with()
            ->willReturn(new ChangeSet([], [], ['file2' => ChangeSet::TYPE_FILE]))
        ;

        $assetsDbafs = $this->createMock(DbafsInterface::class);
        $assetsDbafs
            ->expects($this->once())
            ->method('sync')
            ->with()
            ->willReturn(ChangeSet::createEmpty())
        ;

        $manager = $this->getDbafsManager();
        $manager->register($filesDbafs, 'files');
        $manager->register($filesFooBarDbafs, 'files-foo-bar');
        $manager->register($assetsDbafs, 'assets');

        $changeSet = $manager->sync();
        $itemsToDelete = $changeSet->getItemsToDelete();

        $this->assertCount(2, $itemsToDelete);

        $this->assertSame('files/foo/bar/file1', $itemsToDelete[0]->getPath());
        $this->assertTrue($itemsToDelete[0]->isFile());

        $this->assertSame('files/foo/bar/file2', $itemsToDelete[1]->getPath());
        $this->assertTrue($itemsToDelete[1]->isFile());
    }

    public function testDispatchesSeparateFilesystemEventsOnSync(): void
    {
        $filesChanges = new ChangeSet(
            [['hash' => '1234', 'path' => 'foo', 'type' => ChangeSet::TYPE_FILE]],
            ['bar' => ['path' => 'bar2']],
            ['baz' => ChangeSet::TYPE_FILE],
        );

        $assetsChanges = new ChangeSet([], [], ['archive.zip' => ChangeSet::TYPE_FILE]);

        $filesDbafs = $this->createStub(DbafsInterface::class);
        $filesDbafs
            ->method('sync')
            ->willReturn($filesChanges)
        ;

        $assetsDbafs = $this->createStub(DbafsInterface::class);
        $assetsDbafs
            ->method('sync')
            ->willReturn($assetsChanges)
        ;

        $events = [];

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher
            ->expects($this->exactly(2))
            ->method('dispatch')
            ->willReturnCallback(
                static function (DbafsChangeEvent $event) use (&$events): DbafsChangeEvent {
                    $events[$event->getFilesystemName()] = $event->getChangeSet();

                    return $event;
                },
            )
        ;

        $manager = $this->getDbafsManager($eventDispatcher);
        $manager->register($filesDbafs, 'user-files');
        $manager->register($assetsDbafs, 'assets');

        $changeSet = $manager->sync();

        $this->assertSame(['assets' => $assetsChanges, 'user-files' => $filesChanges], $events);
        $this->assertSame('files/foo', $changeSet->getItemsToCreate()[0]->getPath());
        $this->assertSame('files/bar', $changeSet->getItemsToUpdate()[0]->getExistingPath());
        $this->assertSame('files/bar2', $changeSet->getItemsToUpdate()[0]->getNewPath());
        $this->assertSame('assets/archive.zip', $changeSet->getItemsToDelete()[0]->getPath());
        $this->assertSame('files/baz', $changeSet->getItemsToDelete()[1]->getPath());
    }

    /**
     * @param (EventDispatcherInterface&MockObject)|null $eventDispatcher
     */
    private function getDbafsManager(EventDispatcherInterface|null $eventDispatcher = null): DbafsManager
    {
        $prefixes = [
            'abc' => 'abc',
            'abc-def' => 'abc/def',
            'assets' => 'assets',
            'assets-images' => 'assets/images',
            'bar-files' => 'foo/bar',
            'baz' => 'baz',
            'files' => 'files',
            'files-foo-bar' => 'files/foo/bar',
            'files-media' => 'files/media',
            'foo' => 'foo',
            'foo-bar' => 'foo/bar',
            'foo-bar-baz' => 'foo/bar/baz',
            'foo-files' => 'foo',
            'other' => 'other',
            'root' => '',
            'user-files' => 'files',
        ];

        $registry = new VirtualFilesystemRegistry(new ServiceLocator([]), array_map(static fn (string $prefix): array => ['prefix' => $prefix], $prefixes));

        return new DbafsManager($eventDispatcher ?? $this->createStub(EventDispatcherInterface::class), $registry);
    }

    private function getDbafsListingRecords(string $path, array $listing, bool $deep): DbafsInterface
    {
        $dbafs = $this->createMock(DbafsInterface::class);
        $dbafs
            ->expects($this->once())
            ->method('getRecords')
            ->with($path, $deep)
            ->willReturn(
                array_map(
                    static fn (string $listingPath): FilesystemItem => new FilesystemItem(true, $listingPath),
                    $listing,
                ),
            )
        ;

        return $dbafs;
    }

    private function getDbafsWithProperties(int $featureFlags): DbafsInterface&Stub
    {
        $dbafs = $this->createStub(DbafsInterface::class);
        $dbafs
            ->method('getSupportedFeatures')
            ->willReturn($featureFlags)
        ;

        return $dbafs;
    }

    /**
     * @param array<string, Uuid> $mapping
     */
    private function getDbafsCoveringUuids(array $mapping): DbafsInterface
    {
        $dbafs = $this->createStub(DbafsInterface::class);
        $dbafs
            ->method('getPathFromUuid')
            ->willReturnCallback(static fn (Uuid $uuidToCompare): string|null => array_find_key($mapping, static fn ($uuid) => 0 === $uuidToCompare->compare($uuid)))
        ;

        return $dbafs;
    }

    private function getDbafsWithExtraMetadata(string $path, ExtraMetadata $extraMetadata): DbafsInterface
    {
        $dbafs = $this->createStub(DbafsInterface::class);
        $dbafs
            ->method('getRecord')
            ->willReturnMap([[$path, new FilesystemItem(true, $path, 0, 0, 'application/x-empty', $extraMetadata)]])
        ;

        return $dbafs;
    }
}
