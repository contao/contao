<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Filesystem;

use Contao\CoreBundle\Filesystem\CompositeMetadataValidator;
use Contao\CoreBundle\Filesystem\Dbafs\ChangeSet\ChangeSet;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsInterface;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsManager;
use Contao\CoreBundle\Filesystem\Dbafs\UnableToResolveUuidException;
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Filesystem\FileDownloadHelper;
use Contao\CoreBundle\Filesystem\FilesystemItem;
use Contao\CoreBundle\Filesystem\FilesystemItemIterator;
use Contao\CoreBundle\Filesystem\MountManager;
use Contao\CoreBundle\Filesystem\VirtualFilesystem;
use Contao\CoreBundle\Filesystem\VirtualFilesystemDecoratorTrait;
use Contao\CoreBundle\Filesystem\VirtualFilesystemException;
use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;
use Contao\CoreBundle\Filesystem\VirtualFilesystemRegistry;
use Contao\CoreBundle\Tests\TestCase;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Uuid;

class VirtualFilesystemTest extends TestCase
{
    private Uuid $defaultUuid;

    protected function setUp(): void
    {
        parent::setUp();

        $this->defaultUuid = Uuid::v1();
    }

    public function testDecoratorOverridesLazyAndPreloadedMimeTypes(): void
    {
        $inner = $this->createStub(VirtualFilesystemInterface::class);
        $inner
            ->method('get')
            ->willReturn(new FilesystemItem(true, 'manual', mimeType: fn () => $this->fail('Unexpected MIME type lookup.')))
        ;
        $inner
            ->method('listContents')
            ->willReturn(new FilesystemItemIterator([new FilesystemItem(true, 'manual', mimeType: 'text/plain')]))
        ;

        $storage = new class($inner) implements VirtualFilesystemInterface {
            /** @phpstan-use VirtualFilesystemDecoratorTrait<VirtualFilesystemInterface> */
            use VirtualFilesystemDecoratorTrait;

            public function __construct(VirtualFilesystemInterface $inner)
            {
                $this->inner = $inner;
            }

            public function getMimeType(Uuid|string $location, int $accessFlags = self::NONE): string
            {
                return 'application/pdf';
            }

            protected function decorateItem(FilesystemItem $item): FilesystemItem
            {
                return $item->isFile() ? $item->withMimeType('application/pdf') : $item;
            }
        };

        $this->assertSame('application/pdf', $storage->getMimeType('manual'));

        foreach ([$storage->get('manual'), $storage->listContents('')->first()] as $item) {
            $this->assertSame('application/pdf', $item->getMimeType());
            $this->assertSame($storage, $item->getReference()->filesystem);
        }
    }

    public function testDefaultsToEmptyPrefix(): void
    {
        $mountManager = $this->createMock(MountManager::class);
        $mountManager
            ->expects($this->once())
            ->method('write')
            ->with('foo', 'bar')
        ;

        $virtualFilesystem = new VirtualFilesystem(
            $mountManager,
            $this->createStub(DbafsManager::class),
        );

        $virtualFilesystem->write('foo', 'bar');
    }

    public function testRetReadOnly(): void
    {
        $filesystem = new VirtualFilesystem(
            $this->createStub(MountManager::class),
            $this->createStub(DbafsManager::class),
            '',
            false,
        );

        $readOnlyFilesystem = new VirtualFilesystem(
            $this->createStub(MountManager::class),
            $this->createStub(DbafsManager::class),
            '',
            true,
        );

        $this->assertFalse($filesystem->isReadOnly());
        $this->assertTrue($readOnlyFilesystem->isReadOnly());
    }

    #[DataProvider('provideInvalidPaths')]
    public function testPreventsEscapingBounds(string $path, string $message): void
    {
        $filesystem = new VirtualFilesystem(
            $this->createStub(MountManager::class),
            $this->createStub(DbafsManager::class),
            'prefix',
        );

        $this->expectException(\OutOfBoundsException::class);
        $this->expectExceptionMessage($message);

        $filesystem->read($path);
    }

    #[DataProvider('provideInvalidPaths')]
    public function testPreventsEscapingBoundsViaUUIDs(string $path, string $message): void
    {
        $dbafsManager = $this->createStub(DbafsManager::class);
        $dbafsManager
            ->method('resolveUuid')
            ->willReturn($path)
        ;

        $filesystem = new VirtualFilesystem(
            $this->createStub(MountManager::class),
            $dbafsManager,
            'prefix',
        );

        $this->expectException(\OutOfBoundsException::class);
        $this->expectExceptionMessage($message);

        $filesystem->read($this->defaultUuid);
    }

    public static function provideInvalidPaths(): iterable
    {
        yield 'relative path up' => [
            '../other/resource',
            'Virtual filesystem path "../other/resource" must not escape the filesystem boundary.',
        ];

        yield 'relative path with .. in the middle' => [
            'some/../../other/resource',
            'Virtual filesystem path "../other/resource" must not escape the filesystem boundary.',
        ];

        yield 'absolute path' => [
            '/some/place',
            'Virtual filesystem path "/some/place" cannot be absolute.',
        ];
    }

    #[DataProvider('provideResourceExistsResults')]
    public function testResourceExistsWithUuid(bool $resourceExists): void
    {
        $uuid = $this->defaultUuid;

        $dbafsManager = $this->createMock(DbafsManager::class);

        $invocationMocker = $dbafsManager
            ->expects($this->exactly(3))
            ->method('resolveUuid')
            ->with($uuid, 'prefix')
        ;

        if (!$resourceExists) {
            $invocationMocker->willThrowException(new UnableToResolveUuidException($uuid));
        }

        $filesystem = new VirtualFilesystem(
            $this->createStub(MountManager::class),
            $dbafsManager,
            'prefix',
        );

        $this->assertSame($resourceExists, $filesystem->fileExists($uuid));
        $this->assertSame($resourceExists, $filesystem->directoryExists($uuid));
        $this->assertSame($resourceExists, $filesystem->has($uuid));
    }

    public static function provideResourceExistsResults(): iterable
    {
        yield 'resource found' => [true];
        yield 'resource not found' => [false];
    }

    #[DataProvider('provideInvalidAccessFlags')]
    public function testResourceExistsThrowsWithUuidAndInvalidAccessFlags(int $invalidAccessFlags): void
    {
        $filesystem = new VirtualFilesystem(
            $this->createStub(MountManager::class),
            $this->createStub(DbafsManager::class),
        );

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Cannot use a UUID in combination with VirtualFilesystem::BYPASS_DBAFS to check if a resource exists.');

        $filesystem->has(Uuid::v1(), $invalidAccessFlags);
    }

    #[DataProvider('provideInvalidAccessFlags')]
    public function testFileExistsThrowsWithUuidAndInvalidAccessFlags(int $invalidAccessFlags): void
    {
        $filesystem = new VirtualFilesystem(
            $this->createStub(MountManager::class),
            $this->createStub(DbafsManager::class),
        );

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Cannot use a UUID in combination with VirtualFilesystem::BYPASS_DBAFS to check if a resource exists.');

        $filesystem->fileExists(Uuid::v1(), $invalidAccessFlags);
    }

    #[DataProvider('provideInvalidAccessFlags')]
    public function testDirectoryExistsThrowsWithUuidAndInvalidAccessFlags(int $invalidAccessFlags): void
    {
        $filesystem = new VirtualFilesystem(
            $this->createStub(MountManager::class),
            $this->createStub(DbafsManager::class),
        );

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Cannot use a UUID in combination with VirtualFilesystem::BYPASS_DBAFS to check if a resource exists.');

        $filesystem->directoryExists(Uuid::v1(), $invalidAccessFlags);
    }

    public static function provideInvalidAccessFlags(): iterable
    {
        yield 'bypass DBAFS' => [VirtualFilesystemInterface::BYPASS_DBAFS];
        yield 'bypass DBAFS, but still sync' => [VirtualFilesystemInterface::FORCE_SYNC | VirtualFilesystemInterface::BYPASS_DBAFS];
    }

    #[DataProvider('provideResourceExistsResults')]
    public function testFileExistsReadsFromMountManagerAndSyncsDbafs(bool $resourceExists): void
    {
        $mountManager = $this->createMock(MountManager::class);
        $mountManager
            // Called once each for fileExists() and has()
            ->expects($this->exactly(4))
            ->method('fileExists')
            ->with('prefix/path')
            ->willReturn($resourceExists)
        ;
        $mountManager
            // Called once each for directoryExists() and once each for has() if resource
            // does not exist
            ->expects($this->exactly($resourceExists ? 2 : 4))
            ->method('directoryExists')
            ->with('prefix/path')
            ->willReturn($resourceExists)
        ;

        $dbafsManager = $this->createMock(DbafsManager::class);
        $dbafsManager
            // Called every time
            ->expects($this->exactly(6))
            ->method('sync')
            ->with('prefix/path')
        ;
        $dbafsManager
            ->expects($this->exactly(3))
            ->method('match')
            ->with('prefix/path')
            ->willReturn(false)
        ;

        $filesystem = new VirtualFilesystem($mountManager, $dbafsManager, 'prefix');

        foreach (['has', 'fileExists', 'directoryExists'] as $method) {
            $this->assertSame(
                $resourceExists,
                $filesystem->$method('path', VirtualFilesystemInterface::FORCE_SYNC),
            );

            $this->assertSame(
                $resourceExists,
                $filesystem->$method('path', VirtualFilesystemInterface::FORCE_SYNC | VirtualFilesystemInterface::BYPASS_DBAFS),
            );
        }
    }

    #[DataProvider('provideResourceExistsResults')]
    public function testResourceExistsReadsFromDbafsManager(bool $resourceExists): void
    {
        $mountManager = $this->createMock(MountManager::class);
        $mountManager
            ->expects($this->never())
            ->method('fileExists')
        ;
        $mountManager
            ->expects($this->never())
            ->method('directoryExists')
        ;

        $dbafsManager = $this->createStub(DbafsManager::class);
        $dbafsManager
            ->method('match')
            ->willReturnMap([['prefix/path', true]])
        ;
        $dbafsManager
            ->method('fileExists')
            ->willReturnMap([['prefix/path', $resourceExists]])
        ;
        $dbafsManager
            ->method('directoryExists')
            ->willReturnMap([['prefix/path', $resourceExists]])
        ;
        $dbafsManager
            ->method('has')
            ->willReturnMap([['prefix/path', $resourceExists]])
        ;

        $filesystem = new VirtualFilesystem($mountManager, $dbafsManager, 'prefix');

        $this->assertSame($resourceExists, $filesystem->fileExists('path'));
        $this->assertSame($resourceExists, $filesystem->directoryExists('path'));
        $this->assertSame($resourceExists, $filesystem->has('path'));
    }

    public function testRead(): void
    {
        $mountManager = $this->mockMountManagerWithCall('read', [], 'foo');
        $filesystem = $this->getVirtualFilesystem($mountManager);

        $this->assertSame('foo', $filesystem->read('path'));
        $this->assertSame('foo', $filesystem->read($this->defaultUuid));
    }

    public function testReadStream(): void
    {
        $resource = tmpfile();

        $mountManager = $this->mockMountManagerWithCall('readStream', [], $resource);
        $filesystem = $this->getVirtualFilesystem($mountManager);

        $this->assertSame($resource, $filesystem->readStream('path'));
        $this->assertSame($resource, $filesystem->readStream($this->defaultUuid));

        fclose($resource);
    }

    public function testWrite(): void
    {
        $mountManager = $this->mockMountManagerWithCall('write', ['foo', ['some' => 'option']]);

        $filesystem = $this->getVirtualFilesystem($mountManager, ['prefix/path']);
        $filesystem->write('path', 'foo', ['some' => 'option']);
        $filesystem->write($this->defaultUuid, 'foo', ['some' => 'option']);
    }

    public function testWriteStream(): void
    {
        $resource = tmpfile();

        $mountManager = $this->mockMountManagerWithCall('writeStream', [$resource, ['some' => 'option']]);

        $filesystem = $this->getVirtualFilesystem($mountManager, ['prefix/path']);
        $filesystem->writeStream('path', $resource, ['some' => 'option']);
        $filesystem->writeStream($this->defaultUuid, $resource, ['some' => 'option']);

        fclose($resource);
    }

    public function testDelete(): void
    {
        $mountManager = $this->mockMountManagerWithCall('delete');

        $filesystem = $this->getVirtualFilesystem($mountManager, ['prefix/path']);
        $filesystem->delete('path');
        $filesystem->delete($this->defaultUuid);
    }

    public function testDeleteDirectory(): void
    {
        $mountManager = $this->mockMountManagerWithCall('deleteDirectory');

        $filesystem = $this->getVirtualFilesystem($mountManager, ['prefix/path']);
        $filesystem->deleteDirectory('path');
        $filesystem->deleteDirectory($this->defaultUuid);
    }

    public function testCreateDirectory(): void
    {
        $mountManager = $this->mockMountManagerWithCall('createDirectory', [['some' => 'option']]);

        $filesystem = $this->getVirtualFilesystem($mountManager, ['prefix/path']);
        $filesystem->createDirectory('path', ['some' => 'option']);
        $filesystem->createDirectory($this->defaultUuid, ['some' => 'option']);
    }

    public function testCopy(): void
    {
        $mountManager = $this->mockMountManagerWithCall('copy', ['prefix/to/path', ['some' => 'option']]);

        $filesystem = $this->getVirtualFilesystem($mountManager, ['prefix/path', 'prefix/to/path']);
        $filesystem->copy('path', 'to/path', ['some' => 'option']);
        $filesystem->copy($this->defaultUuid, 'to/path', ['some' => 'option']);
    }

    public function testMove(): void
    {
        $mountManager = $this->mockMountManagerWithCall('move', ['prefix/to/path', ['some' => 'option']]);

        $filesystem = $this->getVirtualFilesystem($mountManager, ['prefix/path', 'prefix/to/path']);
        $filesystem->move('path', 'to/path', ['some' => 'option']);
        $filesystem->move($this->defaultUuid, 'to/path', ['some' => 'option']);
    }

    public function testGetFilesystemItems(): void
    {
        $handlerInvocationCount = 0;

        $mountManager = $this->createStub(MountManager::class);
        $mountManager
            ->method('fileExists')
            ->willReturnCallback(static fn (string $path): bool => 'foo/file_a' === $path)
        ;
        $mountManager
            ->method('directoryExists')
            ->willReturnCallback(static fn (string $path): bool => 'foo/dir_a' === $path)
        ;
        $mountManager
            ->method('getLastModified')
            ->willReturnCallback(
                static function () use (&$handlerInvocationCount): int {
                    ++$handlerInvocationCount;

                    return 54321;
                },
            )
        ;
        $mountManager
            ->method('getFileSize')
            ->willReturnCallback(
                static function () use (&$handlerInvocationCount): int {
                    ++$handlerInvocationCount;

                    return 2048;
                },
            )
        ;
        $mountManager
            ->method('getMimeType')
            ->willReturnCallback(
                static function () use (&$handlerInvocationCount): string {
                    ++$handlerInvocationCount;

                    return 'text/csv';
                },
            )
        ;

        $dbafs = $this->createMock(DbafsInterface::class);
        $dbafs
            ->method('getSupportedFeatures')
            ->willReturn(DbafsInterface::FEATURE_LAST_MODIFIED | DbafsInterface::FEATURE_FILE_SIZE | DbafsInterface::FEATURE_MIME_TYPE)
        ;
        $dbafs
            ->method('getRecord')
            ->willReturnCallback(
                static function (string $path) use (&$handlerInvocationCount): FilesystemItem|null {
                    $items = [
                        'file_b' => new FilesystemItem(
                            true,
                            'foo/file_b',
                            static function () use (&$handlerInvocationCount) {
                                ++$handlerInvocationCount;

                                return 12345;
                            },
                            static function () use (&$handlerInvocationCount) {
                                ++$handlerInvocationCount;

                                return 1024;
                            },
                            static function () use (&$handlerInvocationCount) {
                                ++$handlerInvocationCount;

                                return 'image/png';
                            },
                            static function () use (&$handlerInvocationCount) {
                                ++$handlerInvocationCount;

                                return new ExtraMetadata(['extra' => 'data']);
                            },
                        ),
                        'dir_b' => new FilesystemItem(false, 'foo/dir_b'),
                    ];

                    return $items[$path] ?? null;
                },
            )
        ;
        $dbafs
            ->expects($this->once())
            ->method('sync')
            ->willReturn(new ChangeSet([], [], []))
        ;

        $dbafsManager = new DbafsManager($this->createStub(EventDispatcherInterface::class), $this->createStub(VirtualFilesystemRegistry::class), new CompositeMetadataValidator());
        $filesystem = new VirtualFilesystem($mountManager, $dbafsManager, 'foo');

        $dbafsManager->register($dbafs, 'foo', $filesystem);

        // Read from the MountManager
        $this->assertNull($filesystem->get('non-existing', VirtualFilesystemInterface::BYPASS_DBAFS));

        $directoryA = $filesystem->get('dir_a', VirtualFilesystemInterface::BYPASS_DBAFS);
        $fileA = $filesystem->get('file_a', VirtualFilesystemInterface::BYPASS_DBAFS);

        $this->assertInstanceOf(FilesystemItem::class, $directoryA);
        $this->assertFalse($directoryA->isFile());
        $this->assertSame('dir_a', $directoryA->getPath());

        $this->assertInstanceOf(FilesystemItem::class, $fileA);
        $this->assertTrue($fileA->isFile());

        $this->assertSame(0, $handlerInvocationCount);

        $this->assertSame(54321, $fileA->getLastModified());
        $this->assertSame(2048, $fileA->getFileSize());
        $this->assertSame('text/csv', $fileA->getMimeType());

        /** @phpstan-ignore method.impossibleType */
        $this->assertSame(3, $handlerInvocationCount);

        // Read from the DbafsManager
        $this->assertNull($filesystem->get('non-existing'));

        $directoryB = $filesystem->get('dir_b', VirtualFilesystemInterface::FORCE_SYNC);
        $fileB = $filesystem->get('file_b');

        $this->assertInstanceOf(FilesystemItem::class, $directoryB);
        $this->assertFalse($directoryB->isFile());
        $this->assertSame('dir_b', $directoryB->getPath());

        $this->assertInstanceOf(FilesystemItem::class, $fileB);
        $this->assertTrue($fileB->isFile());

        /** @phpstan-ignore method.impossibleType */
        $this->assertSame(3, $handlerInvocationCount);

        $this->assertSame(12345, $fileB->getLastModified());
        $this->assertSame(1024, $fileB->getFileSize());
        $this->assertSame('image/png', $fileB->getMimeType());
        $this->assertSame(['extra' => 'data'], $fileB->getExtraMetadata()->all());

        /** @phpstan-ignore method.impossibleType */
        $this->assertSame(7, $handlerInvocationCount);
    }

    #[DataProvider('provideMountManagerListings')]
    public function testListContentsYieldsFromMountManager(bool $deep, array $listing, array $expected): void
    {
        $mountManager = $this->createStub(MountManager::class);
        $mountManager
            ->method('listContents')
            ->willReturnMap([['prefix/foo/bar', $deep, $this->getGenerator($listing)]])
        ;

        $dbafsManager = $this->createMock(DbafsManager::class);
        $dbafsManager
            ->expects($this->never())
            ->method('listContents')
        ;
        $dbafsManager
            ->expects($this->never())
            ->method('getExtraMetadata')
        ;

        $filesystem = new VirtualFilesystem($mountManager, $dbafsManager, 'prefix');
        $listedContents = $filesystem->listContents('foo/bar', $deep, VirtualFilesystemInterface::BYPASS_DBAFS)->toArray();

        $this->assertSame([], $listedContents[0]->getExtraMetadata()->all());

        // Normalize listing for comparison
        $listing = array_map(
            static fn (FilesystemItem $i): string => \sprintf('%s (%s)', $i->getPath(), $i->isFile() ? 'file' : 'dir'),
            $listedContents,
        );

        sort($listing);

        $this->assertSame($expected, $listing);
    }

    public static function provideMountManagerListings(): iterable
    {
        yield 'shallow' => [
            false,
            [
                new FilesystemItem(true, 'prefix/foo/bar/file'),
                new FilesystemItem(false, 'prefix/foo/bar/things'),
            ],
            [
                'foo/bar/file (file)',
                'foo/bar/things (dir)',
            ],
        ];

        yield 'deep' => [
            true,
            [
                new FilesystemItem(true, 'prefix/foo/bar/file'),
                new FilesystemItem(false, 'prefix/foo/bar/things'),
                new FilesystemItem(true, 'prefix/foo/bar/things/a'),
                new FilesystemItem(true, 'prefix/foo/bar/things/b'),
                new FilesystemItem(false, 'prefix/foo/bar/things/more'),
            ],
            [
                'foo/bar/file (file)',
                'foo/bar/things (dir)',
                'foo/bar/things/a (file)',
                'foo/bar/things/b (file)',
                'foo/bar/things/more (dir)',
            ],
        ];
    }

    #[DataProvider('provideDbafsManagerListings')]
    public function testListContentsYieldsFromDbafsManager(bool $deep, array $listing, array $expected): void
    {
        $mountManager = $this->createMock(MountManager::class);
        $mountManager
            ->expects($this->never())
            ->method('listContents')
        ;
        $mountManager
            ->expects($this->once())
            ->method('getFileSize')
            ->willReturn(1024)
            ->with('prefix/foo/bar/file')
        ;

        $dbafsManager = $this->createMock(DbafsManager::class);
        $dbafsManager
            ->expects($this->once())
            ->method('match')
            ->with('prefix/foo/bar')
            ->willReturn(true)
        ;
        $dbafsManager
            ->expects($this->once())
            ->method('listContents')
            ->with('prefix/foo/bar', $deep)
            ->willReturn($this->getGenerator($listing))
        ;
        $dbafsManager
            ->expects($this->once())
            ->method('getExtraMetadata')
            ->with('prefix/foo/bar/file')
            ->willReturn(new ExtraMetadata(['extra' => 'merged']))
        ;
        $dbafsManager
            ->expects($this->once())
            ->method('getUuid')
            ->with('prefix/foo/bar/file', 'prefix')
            ->willReturn($this->defaultUuid)
        ;

        $filesystem = new VirtualFilesystem($mountManager, $dbafsManager, 'prefix');
        $listedContents = $filesystem->listContents('foo/bar', $deep)->toArray();

        $this->assertSame(['extra' => 'merged'], $listedContents[0]->getExtraMetadata()->all());
        $this->assertSame($this->defaultUuid, $listedContents[0]->getUuid());
        $this->assertSame(1024, $listedContents[0]->getFileSize());

        // Normalize listing for comparison
        $listing = array_map(
            static fn (FilesystemItem $i): string => \sprintf('%s (%s)', $i->getPath(), $i->isFile() ? 'file' : 'dir'),
            $listedContents,
        );

        sort($listing);

        $this->assertSame($expected, $listing);
    }

    public static function provideDbafsManagerListings(): iterable
    {
        yield 'shallow' => [
            false,
            [
                new FilesystemItem(
                    true,
                    'prefix/foo/bar/file',
                    null,
                    null,
                    null,
                    new ExtraMetadata(['extra' => 'data']),
                ),
                new FilesystemItem(false, 'prefix/foo/bar/things'),
            ],
            [
                'foo/bar/file (file)',
                'foo/bar/things (dir)',
            ],
        ];

        yield 'deep' => [
            true,
            [
                new FilesystemItem(
                    true,
                    'prefix/foo/bar/file',
                    null,
                    null,
                    null,
                    new ExtraMetadata(['extra' => 'data']),
                ),
                new FilesystemItem(false, 'prefix/foo/bar/things'),
                new FilesystemItem(true, 'prefix/foo/bar/things/a'),
                new FilesystemItem(true, 'prefix/foo/bar/things/b'),
                new FilesystemItem(false, 'prefix/foo/bar/things/more'),
            ],
            [
                'foo/bar/file (file)',
                'foo/bar/things (dir)',
                'foo/bar/things/a (file)',
                'foo/bar/things/b (file)',
                'foo/bar/things/more (dir)',
            ],
        ];
    }

    public function testListContentsSyncsDbafs(): void
    {
        $mountManager = $this->createStub(MountManager::class);

        $dbafsManager = $this->createMock(DbafsManager::class);
        $dbafsManager
            ->expects($this->once())
            ->method('match')
            ->with('prefix/foo/bar')
            ->willReturn(true)
        ;
        $dbafsManager
            ->expects($this->once())
            ->method('sync')
            ->with('prefix/foo/bar')
        ;
        $dbafsManager
            ->expects($this->once())
            ->method('listContents')
            ->with('prefix/foo/bar', false)
            ->willReturn($this->getGenerator([new FilesystemItem(true, 'prefix/foo/bar/file')]))
        ;
        $dbafsManager
            ->expects($this->once())
            ->method('getExtraMetadata')
            ->with('prefix/foo/bar/file')
            ->willReturn(new ExtraMetadata(['extra' => 'data']))
        ;

        $filesystem = new VirtualFilesystem($mountManager, $dbafsManager, 'prefix');
        $items = $filesystem->listContents('foo/bar', false, VirtualFilesystemInterface::FORCE_SYNC)->toArray();

        $this->assertSame(['extra' => 'data'], $items[0]->getExtraMetadata()->all());
    }

    #[DataProvider('provideAccessFlags')]
    public function testGetLastModified(int $accessFlags, bool $shouldSync, bool $shouldReadFromDbafs): void
    {
        $this->doTestGetMetadata('lastModified', 123450, $accessFlags, $shouldSync, $shouldReadFromDbafs);
    }

    #[DataProvider('provideAccessFlags')]
    public function testGetFileSize(int $accessFlags, bool $shouldSync, bool $shouldReadFromDbafs): void
    {
        $this->doTestGetMetadata('fileSize', 1024, $accessFlags, $shouldSync, $shouldReadFromDbafs);
    }

    #[DataProvider('provideAccessFlags')]
    public function testGetMimeType(int $accessFlags, bool $shouldSync, bool $shouldReadFromDbafs): void
    {
        $this->doTestGetMetadata('mimeType', 'image/png', $accessFlags, $shouldSync, $shouldReadFromDbafs);
    }

    #[DataProvider('provideAccessFlags')]
    public function testGetExtraMetadata(int $accessFlags, bool $shouldSync, bool $shouldReadFromDbafs): void
    {
        $dbafsManager = $this->createMock(DbafsManager::class);
        $dbafsManager
            ->expects($this->once())
            ->method('resolveUuid')
            ->with($this->defaultUuid, 'prefix')
            ->willReturn('path')
        ;
        $dbafsManager
            ->expects($shouldSync ? $this->exactly(2) : $this->never())
            ->method('sync')
            ->with('prefix/path')
        ;
        $dbafsManager
            ->expects($shouldReadFromDbafs ? $this->exactly(2) : $this->never())
            ->method('getExtraMetadata')
            ->with('prefix/path')
            ->willReturn(new ExtraMetadata(['extra' => 'data']))
        ;

        $filesystem = new VirtualFilesystem(
            $this->createStub(MountManager::class),
            $dbafsManager,
            'prefix',
        );

        $expected = $shouldReadFromDbafs ? ['extra' => 'data'] : [];

        $this->assertSame($expected, $filesystem->getExtraMetadata('path', $accessFlags)->all());
        $this->assertSame($expected, $filesystem->getExtraMetadata($this->defaultUuid, $accessFlags)->all());
    }

    public static function provideAccessFlags(): iterable
    {
        yield 'use DBAFS' => [
            VirtualFilesystemInterface::NONE,
            false,
            true,
        ];

        yield 'force sync' => [
            VirtualFilesystemInterface::FORCE_SYNC,
            true,
            true,
        ];

        yield 'bypass DBAFS' => [
            VirtualFilesystemInterface::BYPASS_DBAFS,
            false,
            false,
        ];

        yield 'bypass DBAFS, but still sync' => [
            VirtualFilesystemInterface::FORCE_SYNC | VirtualFilesystemInterface::BYPASS_DBAFS,
            true,
            false,
        ];
    }

    public function testSetExtraMetadata(): void
    {
        $extraMetadata = new ExtraMetadata(['extra' => 'data']);

        $dbafsManager = $this->createMock(DbafsManager::class);
        $dbafsManager
            ->expects($this->once())
            ->method('resolveUuid')
            ->with($this->defaultUuid, 'prefix')
            ->willReturn('path')
        ;
        $dbafsManager
            ->expects($this->exactly(2))
            ->method('setExtraMetadata')
            ->with('prefix/path', $extraMetadata)
        ;

        $filesystem = new VirtualFilesystem(
            $this->createStub(MountManager::class),
            $dbafsManager,
            'prefix',
        );

        $filesystem->setExtraMetadata('path', $extraMetadata);
        $filesystem->setExtraMetadata($this->defaultUuid, $extraMetadata);
    }

    #[DataProvider('provideReadOnlyMethods')]
    public function testDisallowsMutatingAReadOnlyFilesystem(mixed ...$arguments): void
    {
        $method = array_shift($arguments);

        $readOnlyFilesystem = new VirtualFilesystem(
            $this->createStub(MountManager::class),
            $this->createStub(DbafsManager::class),
            '',
            true,
        );

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Tried to mutate a readonly filesystem instance.');

        $readOnlyFilesystem->$method(...$arguments);
    }

    public static function provideReadOnlyMethods(): iterable
    {
        yield 'write' => [
            'write',
            'foo/bar',
            'content',
        ];

        yield 'writeStream' => [
            'write',
            'foo/bar',
            'stream-content',
        ];

        yield 'delete' => [
            'delete',
            'foo/bar',
        ];

        yield 'delete directory' => [
            'deleteDirectory',
            'foo/bar',
        ];

        yield 'create directory' => [
            'createDirectory',
            'foo/bar',
        ];

        yield 'copy' => [
            'copy',
            'foo/bar',
            'foo/baz',
        ];

        yield 'move' => [
            'move',
            'foo/bar',
            'foo/baz',
        ];

        yield 'set extra metadata' => [
            'setExtraMetadata',
            'foo/bar',
            new ExtraMetadata(['some' => 'data']),
        ];
    }

    public function testFailsWithNonUtf8Paths(): void
    {
        // Set a compatible codepage under Windows, so that dirname() calls used in the
        // InMemoryFilesystemAdapter implementation do not alter our non-UTF-8 test paths.
        if (\function_exists('sapi_windows_cp_set')) {
            sapi_windows_cp_set(1252);
        }

        $filesystem = new VirtualFilesystem(
            new MountManager($this->createStub(FileDownloadHelper::class))->mount(new InMemoryFilesystemAdapter()),
            $this->createStub(DbafsManager::class),
        );

        $filesystem->createDirectory("b\xE4r");

        $this->expectException(VirtualFilesystemException::class);
        $this->expectExceptionMessage("The path \"b\xE4r\" is not supported, because it contains non-UTF-8 characters.");

        iterator_to_array($filesystem->listContents('', true));
    }

    private function doTestGetMetadata(string $property, mixed $value, int $accessFlags, bool $shouldSync, bool $shouldReadFromDbafs): void
    {
        $method = \sprintf('get%s', ucfirst($property));

        $mountManager = $this->createStub(MountManager::class);
        $mountManager
            ->method($method)
            ->willReturn($value)
        ;

        $dbafsManager = $this->createMock(DbafsManager::class);
        $dbafsManager
            ->expects($this->once())
            ->method('resolveUuid')
            ->with($this->defaultUuid, 'prefix')
            ->willReturn('path1')
        ;
        $dbafsManager
            ->expects($shouldSync ? $this->exactly(3) : $this->never())
            ->method('sync')
            ->with($this->callback(
                static fn (string $path) => \in_array($path, ['prefix/path1', 'prefix/path2'], true),
            ))
        ;
        $dbafsManager
            ->expects($shouldReadFromDbafs ? $this->exactly(3) : $this->never())
            ->method($method)
            ->willReturnMap([
                ['prefix/path1', $value],
                ['prefix/path2', null],
            ])
        ;

        $filesystem = new VirtualFilesystem($mountManager, $dbafsManager, 'prefix');

        $this->assertSame($value, $filesystem->$method($this->defaultUuid, $accessFlags));
        $this->assertSame($value, $filesystem->$method('path1', $accessFlags));
        $this->assertSame($value, $filesystem->$method('path2', $accessFlags));
    }

    private function mockMountManagerWithCall(string $method, array $additionalArguments = [], mixed $return = null): MockObject&MountManager
    {
        $mountManager = $this->createMock(MountManager::class);

        $invocationMocker = $mountManager
            ->expects($this->exactly(2))
            ->method($method)
            ->with('prefix/path', ...$additionalArguments)
        ;

        if (null !== $return) {
            $invocationMocker->willReturn($return);
        }

        return $mountManager;
    }

    private function getVirtualFilesystem(MountManager $mountManager, array|null $sync = null): VirtualFilesystem
    {
        $dbafsManager = $this->createMock(DbafsManager::class);
        $dbafsManager
            ->expects($this->once())
            ->method('resolveUuid')
            ->with($this->defaultUuid, 'prefix')
            ->willReturn('path')
        ;
        $dbafsManager
            ->expects(null !== $sync ? $this->exactly(2) : $this->never())
            ->method('sync')
            ->with(...($sync ?? []))
        ;

        return new VirtualFilesystem($mountManager, $dbafsManager, 'prefix');
    }

    /**
     * @template T
     *
     * @param array<T> $array
     *
     * @return \Generator<T>
     */
    private function getGenerator(array $array): iterable
    {
        foreach ($array as $item) {
            yield $item;
        }
    }
}
