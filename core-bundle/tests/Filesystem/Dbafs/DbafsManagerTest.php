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

use Contao\CoreBundle\Filesystem\CompositeMetadataValidator;
use Contao\CoreBundle\Filesystem\Dbafs\ChangeSet\ChangeSet;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsChangeEvent;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsInterface;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsManager;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataChangeSet;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataField;
use Contao\CoreBundle\Filesystem\Dbafs\UnableToResolveUuidException;
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Filesystem\FilesystemItem;
use Contao\CoreBundle\Filesystem\InvalidMetadataException;
use Contao\CoreBundle\Filesystem\MetadataValidatorInterface;
use Contao\CoreBundle\Filesystem\MountManager;
use Contao\CoreBundle\Filesystem\Reference\PathReference;
use Contao\CoreBundle\Filesystem\VirtualFilesystem;
use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;
use Contao\CoreBundle\Filesystem\VirtualFilesystemRegistry;
use Contao\CoreBundle\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

class DbafsManagerTest extends TestCase
{
    public function testRegisterAndMatchDbafs(): void
    {
        $manager = $this->getDbafsManager();

        $manager->register(
            $this->getDbafsWithProperties(DbafsInterface::FEATURE_LAST_MODIFIED),
            'foo',
            $this->createStub(VirtualFilesystemInterface::class),
        );

        $manager->register(
            $this->getDbafsWithProperties(DbafsInterface::FEATURE_LAST_MODIFIED | DbafsInterface::FEATURE_FILE_SIZE),
            'foo/bar',
            $this->createStub(VirtualFilesystemInterface::class),
        );

        $manager->register(
            $this->getDbafsWithProperties(DbafsInterface::FEATURES_NONE),
            'baz',
            $this->createStub(VirtualFilesystemInterface::class),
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
            $manager->register($dbafsItem, $path, $this->createStub(VirtualFilesystemInterface::class));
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
            $this->createStub(VirtualFilesystemInterface::class),
        );

        $manager->register(
            $this->getDbafsCoveringUuids([
                'c' => $uuid3,
            ]),
            'other',
            $this->createStub(VirtualFilesystemInterface::class),
        );

        // Resolve without constraining to prefix
        $this->assertSame('foo/a', $manager->resolveUuid($uuid1));
        $this->assertSame('foo/bar/b', $manager->resolveUuid($uuid2));
        $this->assertSame('other/c', $manager->resolveUuid($uuid3));

        // Resolve with constraining to prefix
        $this->assertSame('a', $manager->resolveUuid($uuid1, 'foo'));
        $this->assertSame('bar/b', $manager->resolveUuid($uuid2, 'foo'));
        $this->assertSame('c', $manager->resolveUuid($uuid3, 'other'));

        $this->assertSame('b', $manager->resolveUuid($uuid2, 'foo/bar'));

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
        $manager->register($dbafs, 'foo', $this->createStub(VirtualFilesystemInterface::class));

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
        $manager->register($dbafs1, 'foo', $this->createStub(VirtualFilesystemInterface::class));
        $manager->register($dbafs2, '', $this->createStub(VirtualFilesystemInterface::class));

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
        $manager->register($dbafs1, 'foo', $this->createStub(VirtualFilesystemInterface::class));
        $manager->register($dbafs2, '', $this->createStub(VirtualFilesystemInterface::class));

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
        $manager->register($dbafs1, 'foo', $this->createStub(VirtualFilesystemInterface::class));
        $manager->register($dbafs2, '', $this->createStub(VirtualFilesystemInterface::class));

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
        $manager->register($filesDbafs, 'files', $this->createStub(VirtualFilesystemInterface::class));
        $manager->register($filesMediaDbafs, 'files/media', $this->createStub(VirtualFilesystemInterface::class));

        $this->assertSame(
            [
                'foo' => 'foobar',
                'bar' => 42,
                'baz' => true,
            ],
            $manager->getExtraMetadata('files/media/hilarious-cat.mov')->all(),
        );
    }

    public function testUsesTheBroadestUuidInScopeAndMergesTranslations(): void
    {
        $files = $this->getDbafsWithProperties(DbafsInterface::FEATURES_NONE);
        $photos = $this->getDbafsWithProperties(DbafsInterface::FEATURES_NONE);
        $fileUuid = Uuid::v4();
        $photoUuid = Uuid::v4();

        $file = new FilesystemItem(
            true,
            'photos/a.jpg',
            extraMetadata: new ExtraMetadata()->withLocalized('title', 'de', 'München'),
            uuid: $fileUuid,
        );

        $photo = new FilesystemItem(
            true,
            'a.jpg',
            extraMetadata: new ExtraMetadata()->withLocalized('description', 'en', 'Skyline'),
            uuid: $photoUuid,
        );

        $files
            ->method('getRecord')
            ->willReturnMap([['photos/a.jpg', $file]])
        ;

        $photos
            ->method('getRecord')
            ->willReturnMap([['a.jpg', $photo]])
        ;
        $photos
            ->method('getRecords')
            ->willReturn([$photo])
        ;

        $manager = $this->getDbafsManager();
        $manager->register($files, 'files', $this->createStub(VirtualFilesystemInterface::class));
        $manager->register($photos, 'files/photos', $this->createStub(VirtualFilesystemInterface::class));

        $files
            ->method('getPathFromUuid')
            ->willReturnMap([[$fileUuid, 'photos/a.jpg']])
        ;

        $photos
            ->method('getPathFromUuid')
            ->willReturnMap([[$photoUuid, 'a.jpg']])
        ;

        $filesystem = new VirtualFilesystem($this->createStub(MountManager::class), $manager, 'files');

        foreach (['photos/a.jpg', $fileUuid, $photoUuid] as $location) {
            $this->assertSame($fileUuid, $filesystem->get($location)->getUuid());
        }

        $photosOnly = new VirtualFilesystem($this->createStub(MountManager::class), $manager, 'files/photos');
        $this->assertSame($photoUuid, $photosOnly->get('a.jpg')->getUuid());
        $this->assertSame($photoUuid, $photosOnly->listContents('')->toArray()[0]->getUuid());

        $item = $filesystem->listContents('photos')->toArray()[0];
        $this->assertSame($fileUuid, $item->getUuid());
        $this->assertFalse($item->getExtraMetadata()->has('uuid'));
        $this->assertSame('München', $item->getExtraMetadata()->forLocale('de', 'en')->getTitle());
        $this->assertSame('Skyline', $item->getExtraMetadata()->forLocale('de', 'en')->getDescription());
    }

    public function testDoesNotExposeUuidsFromOutsideTheFilesystemScope(): void
    {
        $file = new FilesystemItem(true, 'private/a.jpg', uuid: Uuid::v4());

        $files = $this->getDbafsWithProperties(DbafsInterface::FEATURES_NONE);
        $files
            ->method('getRecord')
            ->willReturnMap([['private/a.jpg', $file]])
        ;
        $files
            ->method('getRecords')
            ->willReturn([$file])
        ;

        $manager = $this->getDbafsManager();
        $manager->register($files, 'files', $this->createStub(VirtualFilesystemInterface::class));

        $filesystem = new VirtualFilesystem($this->createStub(MountManager::class), $manager, 'files/private');

        $this->assertNull($filesystem->get('a.jpg')->getUuid());
        $this->assertNull($filesystem->listContents('')->toArray()[0]->getUuid());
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
        $manager->register($assetsDbafs, 'assets', $this->createStub(VirtualFilesystemInterface::class));
        $manager->register($assetsImagesDbafs, 'assets/images', $this->createStub(VirtualFilesystemInterface::class));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The metadata key(s) "quality", "compressed" appeared in more than one matching DBAFS for path "assets/images/a.jpg".');

        $manager->getExtraMetadata('assets/images/a.jpg');
    }

    public function testRejectsOverlappingDeclarationsBeforeWriting(): void
    {
        $manager = $this->getDbafsManager();

        foreach (['files', 'files/photos'] as $prefix) {
            $dbafs = $this->createMock(DbafsInterface::class);
            $dbafs
                ->method('getRecord')
                ->willReturn(new FilesystemItem(true, 'a.jpg'))
            ;
            $dbafs
                ->method('getMetadataFields')
                ->willReturn(['location' => new MetadataField('location')])
            ;
            $dbafs
                ->expects($this->never())
                ->method('computeExtraMetadataChangeSet')
            ;

            $manager->register($dbafs, $prefix, $this->createStub(VirtualFilesystemInterface::class));
        }

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The metadata key(s) "location" appeared in more than one matching DBAFS');

        $manager->setExtraMetadata('files/photos/a.jpg', new ExtraMetadata(['location' => 'Munich']));
    }

    public function testSetExtraMetadata(): void
    {
        $extraMetadata = new ExtraMetadata(['some' => 'value']);

        $changeSet = new MetadataChangeSet(new ExtraMetadata(), $extraMetadata);

        $dbafs1 = $this->createMock(DbafsInterface::class);
        $dbafs1
            ->method('getRecord')
            ->willReturn(new FilesystemItem(true, 'bar/baz'))
        ;
        $dbafs1
            ->expects($this->once())
            ->method('computeExtraMetadataChangeSet')
            ->with('bar/baz', $extraMetadata)
            ->willReturn($changeSet)
        ;
        $dbafs1
            ->expects($this->once())
            ->method('applyExtraMetadataChangeSet')
            ->with('bar/baz', $this->identicalTo($changeSet))
        ;

        $dbafs2 = $this->createMock(DbafsInterface::class);
        $dbafs2
            ->expects($this->never())
            ->method('computeExtraMetadataChangeSet')
        ;

        $dbafs3 = $this->createMock(DbafsInterface::class);
        $dbafs3
            ->expects($this->never())
            ->method('computeExtraMetadataChangeSet')
        ;

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher
            ->expects($this->once())
            ->method('dispatch')
            ->with(
                $this->callback(static fn (DbafsChangeEvent $event): bool => [['path' => 'bar/baz']] === $event->getUpdatedPaths()),
                'contao.dbafs.changed.files',
            )
            ->willReturnArgument(0)
        ;

        $validator = $this->createMock(MetadataValidatorInterface::class);
        $validator
            ->expects($this->once())
            ->method('validate')
            ->with(new PathReference('files', 'bar/baz'), $this->identicalTo($changeSet))
            ->willReturn(new ConstraintViolationList())
        ;

        $manager = $this->getDbafsManager($eventDispatcher, ['files' => ['prefix' => 'foo']], $validator);
        $manager->register($dbafs1, 'foo', $this->createStub(VirtualFilesystemInterface::class));
        $manager->register($dbafs2, 'foo/bar', $this->createStub(VirtualFilesystemInterface::class));
        $manager->register($dbafs3, 'other', $this->createStub(VirtualFilesystemInterface::class));

        $checked = [];

        $manager->setExtraMetadata(
            'foo/bar/baz',
            $extraMetadata,
            static function (MetadataChangeSet $changes) use (&$checked): void {
                $checked[] = $changes;
            },
        );

        $this->assertSame([$changeSet], $checked);
    }

    public function testUnchangedMetadataDoesNotDispatchFilesystemChanges(): void
    {
        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher
            ->expects($this->never())
            ->method('dispatch')
        ;

        $validator = $this->createMock(MetadataValidatorInterface::class);
        $validator
            ->expects($this->never())
            ->method('validate')
        ;

        $manager = $this->getDbafsManager($dispatcher, ['files' => ['prefix' => 'files']], $validator);

        $dbafs = $this->createMock(DbafsInterface::class);
        $dbafs
            ->method('getRecord')
            ->willReturn(new FilesystemItem(true, 'a.jpg'))
        ;
        $dbafs
            ->method('computeExtraMetadataChangeSet')
            ->willReturn(new MetadataChangeSet(new ExtraMetadata(), new ExtraMetadata()))
        ;
        $dbafs
            ->expects($this->never())
            ->method('applyExtraMetadataChangeSet')
        ;

        $manager->register($dbafs, 'files', $this->createStub(VirtualFilesystemInterface::class));
        $manager->setExtraMetadata(
            'files/a.jpg',
            new ExtraMetadata(),
            static function (): void {
                self::fail('Unchanged metadata should not trigger the callback.');
            },
        );
    }

    public function testValidatesAllAuthorizedChangesBeforeWritingToAnyDbafs(): void
    {
        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher
            ->expects($this->never())
            ->method('dispatch')
        ;

        $photos = $this->createStub(VirtualFilesystemInterface::class);
        $files = $this->createStub(VirtualFilesystemInterface::class);

        $registry = $this->createStub(VirtualFilesystemRegistry::class);
        $registry
            ->method('getIdentity')
            ->willReturnMap([[$photos, 'pictures'], [$files, 'files']])
        ;
        $registry
            ->method('findByTags')
            ->willReturn(['files' => ['prefix' => 'files']])
        ;

        $validator = $this->createMock(MetadataValidatorInterface::class);
        $manager = new DbafsManager($dispatcher, $registry, $validator);
        $changes = [];

        foreach (['files/photos' => $photos, 'files' => $files] as $prefix => $filesystem) {
            $field = $filesystem === $photos ? 'location' : 'title';
            $changeSet = new MetadataChangeSet(new ExtraMetadata(), new ExtraMetadata([$field => 'Munich']));
            $changes[] = $changeSet;

            $dbafs = $this->createMock(DbafsInterface::class);
            $dbafs
                ->method('getRecord')
                ->willReturn(new FilesystemItem(true, 'a.jpg'))
            ;
            $dbafs
                ->method('getMetadataFields')
                ->willReturn([$field => new MetadataField($field)])
            ;
            $dbafs
                ->method('computeExtraMetadataChangeSet')
                ->willReturn($changeSet)
            ;
            $dbafs
                ->expects($this->never())
                ->method('applyExtraMetadataChangeSet')
            ;

            $manager->register($dbafs, $prefix, $filesystem);
        }

        $calls = [];
        $paths = [];

        $validator
            ->expects($this->exactly(2))
            ->method('validate')
            ->willReturnCallback(
                static function (PathReference $path, MetadataChangeSet $changeSet) use (&$calls, &$paths): ConstraintViolationList {
                    $calls[] = ['validate', $changeSet];
                    $paths[] = $path;

                    $field = $changeSet->changes[0]->field;

                    return new ConstraintViolationList([new ConstraintViolation('Invalid.', null, [], null, $field, 'Munich')]);
                },
            )
        ;

        try {
            $manager->setExtraMetadata(
                'files/photos/a.jpg',
                new ExtraMetadata(['location' => 'Munich', 'title' => 'Munich']),
                static function (MetadataChangeSet $changeSet) use (&$calls): void {
                    $calls[] = ['authorize', $changeSet];
                },
            );

            $this->fail('Expected validation to prevent both writes.');
        } catch (InvalidMetadataException $e) {
            $this->assertCount(2, $e->getViolations());
            $this->assertSame('location', $e->getViolations()[0]->getPropertyPath());
            $this->assertSame('title', $e->getViolations()[1]->getPropertyPath());
        }

        $this->assertSame(
            [
                ['authorize', $changes[0]],
                ['authorize', $changes[1]],
                ['validate', $changes[0]],
                ['validate', $changes[1]],
            ],
            $calls,
        );

        $this->assertEquals([new PathReference('pictures', 'a.jpg'), new PathReference('files', 'photos/a.jpg')], $paths);
    }

    public function testComputesAllChangeSetsBeforeApplyingAny(): void
    {
        $manager = $this->getDbafsManager();

        $photos = $this->createMock(DbafsInterface::class);
        $photos
            ->method('getRecord')
            ->willReturn(new FilesystemItem(true, 'a.jpg'))
        ;
        $photos
            ->method('computeExtraMetadataChangeSet')
            ->willReturn(new MetadataChangeSet(new ExtraMetadata(), new ExtraMetadata(['location' => 'Munich'])))
        ;
        $photos
            ->expects($this->never())
            ->method('applyExtraMetadataChangeSet')
        ;

        $manager->register($photos, 'files/photos', $this->createStub(VirtualFilesystemInterface::class));

        $files = $this->createStub(DbafsInterface::class);
        $files
            ->method('getRecord')
            ->willReturn(new FilesystemItem(true, 'photos/a.jpg'))
        ;
        $files
            ->method('computeExtraMetadataChangeSet')
            ->willThrowException(new \InvalidArgumentException('Invalid metadata.'))
        ;

        $manager->register($files, 'files', $this->createStub(VirtualFilesystemInterface::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid metadata.');

        $manager->setExtraMetadata('files/photos/a.jpg', new ExtraMetadata(['location' => 'Munich']));
    }

    public function testSetExtraMetadataFailsIfNoResourceExists(): void
    {
        $extraMetadata = new ExtraMetadata(['some' => 'value']);

        $dbafs1 = $this->createMock(DbafsInterface::class);
        $dbafs1
            ->expects($this->never())
            ->method('computeExtraMetadataChangeSet')
        ;

        $dbafs2 = $this->createMock(DbafsInterface::class);
        $dbafs2
            ->expects($this->never())
            ->method('computeExtraMetadataChangeSet')
        ;

        $manager = $this->getDbafsManager();
        $manager->register($dbafs1, 'foo', $this->createStub(VirtualFilesystemInterface::class));
        $manager->register($dbafs2, 'foo/bar', $this->createStub(VirtualFilesystemInterface::class));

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
        $manager->register($dbafs1, 'foo', $this->createStub(VirtualFilesystemInterface::class));
        $manager->register($dbafs2, 'foo/bar', $this->createStub(VirtualFilesystemInterface::class));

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
        $manager->register($filesDbafs, 'files', $this->createStub(VirtualFilesystemInterface::class));
        $manager->register($filesFooBarDbafs, 'files/foo/bar', $this->createStub(VirtualFilesystemInterface::class));
        $manager->register($assetsDbafs, 'assets', $this->createStub(VirtualFilesystemInterface::class));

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
        $manager->register($filesDbafs, 'files', $this->createStub(VirtualFilesystemInterface::class));
        $manager->register($filesFooBarDbafs, 'files/foo/bar', $this->createStub(VirtualFilesystemInterface::class));
        $manager->register($assetsDbafs, 'assets', $this->createStub(VirtualFilesystemInterface::class));

        $changeSet = $manager->sync();
        $itemsToDelete = $changeSet->getItemsToDelete();

        $this->assertCount(2, $itemsToDelete);

        $this->assertSame('files/foo/bar/file1', $itemsToDelete[0]->getPath());
        $this->assertTrue($itemsToDelete[0]->isFile());

        $this->assertSame('files/foo/bar/file2', $itemsToDelete[1]->getPath());
        $this->assertTrue($itemsToDelete[1]->isFile());
    }

    public function testDispatchesChangesPerVirtualFilesystem(): void
    {
        $dbafs = $this->createStub(DbafsInterface::class);
        $dbafs
            ->method('sync')
            ->willReturn(new ChangeSet(
                [
                    ['hash' => '1234', 'path' => 'files/documents/shared.txt', 'type' => ChangeSet::TYPE_FILE],
                    ['hash' => '1234', 'path' => 'backups/documents/shared.txt', 'type' => ChangeSet::TYPE_FILE],
                ],
                [
                    'files/documents/old.txt' => ['path' => 'backups/moved.txt'],
                    'files/before.txt' => ['path' => 'files/after.txt', 'hash' => 'new-hash'],
                ],
                ['files/deleted.txt' => ChangeSet::TYPE_FILE],
                ['files/timestamp-only.txt' => 1234],
            ))
        ;

        $nestedDbafs = $this->createStub(DbafsInterface::class);
        $nestedDbafs
            ->method('sync')
            ->willReturn(new ChangeSet(
                [['hash' => '1234', 'path' => 'shared.txt', 'type' => ChangeSet::TYPE_FILE]],
                [],
                [],
            ))
        ;

        $events = [];

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher
            ->expects($this->exactly(4))
            ->method('dispatch')
            ->willReturnCallback(
                static function (DbafsChangeEvent $event, string $eventName) use (&$events): DbafsChangeEvent {
                    $events[$eventName] = $event;

                    return $event;
                },
            )
        ;

        $manager = $this->getDbafsManager($eventDispatcher, [
            'files' => ['prefix' => 'files'],
            'documents' => ['prefix' => 'files/documents'],
            'backups' => ['prefix' => 'backups'],
            'root' => ['prefix' => ''],
            'other' => ['prefix' => 'other'],
            'api_files' => ['api_exposure' => true],
        ]);
        $manager->register($dbafs, '', $this->createStub(VirtualFilesystemInterface::class));
        $manager->register($nestedDbafs, 'files/documents', $this->createStub(VirtualFilesystemInterface::class));

        $changeSet = $manager->sync();

        $this->assertSame('files/documents/old.txt', $changeSet->getItemsToUpdate()[0]->getExistingPath());

        $this->assertSame(
            [
                'contao.dbafs.changed.files',
                'contao.dbafs.changed.documents',
                'contao.dbafs.changed.backups',
                'contao.dbafs.changed.root',
            ],
            array_keys($events),
        );

        $files = $events['contao.dbafs.changed.files'];
        $this->assertEqualsCanonicalizing(['documents/shared.txt', 'documents/old.txt', 'before.txt', 'after.txt', 'deleted.txt'], $files->getAffectedPaths());
        $this->assertSame(['documents/shared.txt'], $files->getCreatedPaths());
        $this->assertSame(['deleted.txt', 'documents/old.txt'], $files->getDeletedPaths());
        $this->assertSame([['path' => 'before.txt', 'newPath' => 'after.txt']], $files->getUpdatedPaths());

        $documents = $events['contao.dbafs.changed.documents'];
        $this->assertSame(['old.txt'], $documents->getDeletedPaths());
        $this->assertEqualsCanonicalizing(['shared.txt', 'old.txt'], $documents->getAffectedPaths());

        $backups = $events['contao.dbafs.changed.backups'];
        $this->assertSame(['documents/shared.txt', 'moved.txt'], $backups->getCreatedPaths());
        $this->assertSame([], $backups->getDeletedPaths());
        $this->assertEqualsCanonicalizing(['documents/shared.txt', 'moved.txt'], $backups->getAffectedPaths());

        $root = $events['contao.dbafs.changed.root'];
        $this->assertCount(2, $root->getCreatedPaths());
        $this->assertCount(1, $root->getDeletedPaths());
        $this->assertSame(['path' => 'files/documents/old.txt', 'newPath' => 'backups/moved.txt'], $root->getUpdatedPaths()[0]);
    }

    /**
     * @param (EventDispatcherInterface&MockObject)|null $eventDispatcher
     */
    private function getDbafsManager(EventDispatcherInterface|null $eventDispatcher = null, array $filesystems = [], MetadataValidatorInterface|null $validator = null): DbafsManager
    {
        $registry = $this->createStub(VirtualFilesystemRegistry::class);
        $registry
            ->method('findByTags')
            ->willReturn($filesystems)
        ;
        $registry
            ->method('getIdentity')
            ->willReturn('files')
        ;

        return new DbafsManager($eventDispatcher ?? $this->createStub(EventDispatcherInterface::class), $registry, $validator ?? new CompositeMetadataValidator());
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
