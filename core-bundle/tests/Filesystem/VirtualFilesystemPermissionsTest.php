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

use Contao\CoreBundle\Exception\AccessDeniedException;
use Contao\CoreBundle\Filesystem\CompositeMetadataValidator;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsInterface;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsManager;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataChangeSet;
use Contao\CoreBundle\Filesystem\DirectoryFilterVirtualFilesystem;
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Filesystem\FilesystemItem;
use Contao\CoreBundle\Filesystem\FilesystemItemIterator;
use Contao\CoreBundle\Filesystem\FilesystemPermissionChecker;
use Contao\CoreBundle\Filesystem\MountManager;
use Contao\CoreBundle\Filesystem\Reference\PathReference;
use Contao\CoreBundle\Filesystem\VirtualFilesystem;
use Contao\CoreBundle\Filesystem\VirtualFilesystemDecoratorTrait;
use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;
use Contao\CoreBundle\Filesystem\VirtualFilesystemRegistry;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\Filesystem\MetadataFieldReference;
use Contao\CoreBundle\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

class VirtualFilesystemPermissionsTest extends TestCase
{
    public function testDecoratorsBindReturnedItemsToThemselves(): void
    {
        $storage = $this->createStub(VirtualFilesystemInterface::class);

        $item = new FilesystemItem(
            true,
            'example.jpg',
            mimeType: fn () => $this->fail('Unexpected MIME type lookup.'),
            uuid: fn () => $this->fail('Unexpected UUID lookup.'),
            storage: $storage,
        );

        $storage
            ->method('get')
            ->willReturn($item)
        ;
        $storage
            ->method('listContents')
            ->willReturn(new FilesystemItemIterator([$item]))
        ;

        $decorator = new class($storage) implements VirtualFilesystemInterface {
            /** @phpstan-use VirtualFilesystemDecoratorTrait<VirtualFilesystemInterface> */
            use VirtualFilesystemDecoratorTrait;

            public function __construct(VirtualFilesystemInterface $storage)
            {
                $this->inner = $storage;
            }
        };

        $reference = $decorator->get('example.jpg')->getReference();
        $this->assertSame($decorator, $reference->filesystem);
        $this->assertSame('example.jpg', $reference->location);
        $this->assertSame($decorator, $decorator->listContents('')->first()->getReference()->filesystem);
        $this->assertSame($storage, $item->getReference()->filesystem);
    }

    #[DataProvider('provideOperationsThatShouldBeDenied')]
    public function testDeniesAccess(string $operation, array $arguments, array|string $permissionToDeny, string $exception): void
    {
        $security = $this->createStub(Security::class);
        $security
            ->method('isGranted')
            ->willReturnCallback(static fn (string $attribute, PathReference|null $subject): bool => (!$subject ? $attribute : [$attribute, $subject->path]) !== $permissionToDeny)
        ;

        $filesystem = $this->createFilesystem(new FilesystemPermissionChecker($security, 'files'));

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage($exception);

        if ('writeStream' === $operation) {
            $arguments[] = fopen('php://memory', 'w+');
        }

        $filesystem->$operation(...$arguments);
    }

    #[DataProvider('provideListingSources')]
    public function testChecksOnlyTheListedDirectoryUntilExtraMetadataIsRequested(bool $useDbafs): void
    {
        $manager = $this->createStub(DbafsManager::class);
        $manager
            ->method('match')
            ->willReturn($useDbafs)
        ;

        $mounts = $this->createStub(MountManager::class);

        $source = $useDbafs ? $manager : $mounts;
        $source
            ->method('listContents')
            ->willReturnCallback(
                static function (): \Generator {
                    yield new FilesystemItem(true, 'uploads/photos/zebra.jpg');
                    yield new FilesystemItem(false, 'uploads/photos/private');
                    yield new FilesystemItem(true, 'uploads/photos/private/lion.jpg');
                },
            )
        ;

        $security = $this->createMock(Security::class);
        $security
            ->expects($this->exactly(2))
            ->method('isGranted')
            ->willReturnCallback(static fn (string $attribute, PathReference $reference): bool => 'photos' === $reference->path)
        ;

        $filesystem = new VirtualFilesystem($mounts, $manager, 'uploads', permissionChecker: new FilesystemPermissionChecker($security, 'animals'));
        $items = $filesystem->listContents('photos', true)->toArray();

        $this->assertCount(3, $items);
        $this->assertSame('photos/private/lion.jpg', $items[2]->getPath());

        $this->expectException(AccessDeniedException::class);

        $items[2]->getExtraMetadata();
    }

    public static function provideListingSources(): iterable
    {
        yield 'DBAFS' => [true];
        yield 'adapter' => [false];
    }

    public function testRejectsInvalidStreamsBeforeResolvingUuidsOrCheckingPermissions(): void
    {
        $dbafs = $this->createMock(DbafsManager::class);
        $dbafs
            ->expects($this->never())
            ->method('resolveUuid')
        ;

        $security = $this->createMock(Security::class);
        $security
            ->expects($this->never())
            ->method('isGranted')
        ;

        $filesystem = new VirtualFilesystem(
            $this->createStub(MountManager::class),
            $dbafs,
            'files',
            permissionChecker: new FilesystemPermissionChecker($security, 'files'),
        );

        $resource = fopen('php://memory', 'w+');
        fclose($resource);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Invalid stream provided');

        $filesystem->writeStream(Uuid::v4(), $resource);
    }

    public static function provideOperationsThatShouldBeDenied(): iterable
    {
        yield 'has' => [
            'has',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH, 'foo'],
            'Access denied to access path at location "foo".',
        ];

        yield 'has with un-normalized path' => [
            'has',
            ['foo/../bar'],
            [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH, 'bar'],
            'Access denied to access path at location "foo/../bar".',
        ];

        yield 'fileExists' => [
            'fileExists',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH, 'foo'],
            'Access denied to access path at location "foo".',
        ];

        yield 'directoryExists' => [
            'directoryExists',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH, 'foo'],
            'Access denied to access path at location "foo".',
        ];

        yield 'read' => [
            'read',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH, 'foo'],
            'Access denied to access path at location "foo".',
        ];

        yield 'readStream' => [
            'readStream',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH, 'foo'],
            'Access denied to access path at location "foo".',
        ];

        yield 'write without subpath access' => [
            'write',
            ['foo', ''],
            [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_SUBPATH, 'foo'],
            'Access denied to access subpath at location "foo".',
        ];

        yield 'write' => [
            'write',
            ['foo', ''],
            ContaoCorePermissions::USER_CAN_UPLOAD_FILES,
            'Access denied to upload files.',
        ];

        yield 'write stream without subpath access' => [
            'writeStream',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_SUBPATH, 'foo'],
            'Access denied to access subpath at location "foo".',
        ];

        yield 'write stream' => [
            'writeStream',
            ['foo'],
            ContaoCorePermissions::USER_CAN_UPLOAD_FILES,
            'Access denied to upload files.',
        ];

        yield 'delete without subpath access' => [
            'delete',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_SUBPATH, 'foo'],
            'Access denied to access subpath at location "foo".',
        ];

        yield 'delete' => [
            'delete',
            ['foo'],
            ContaoCorePermissions::USER_CAN_DELETE_FILE,
            'Access denied to delete file.',
        ];

        yield 'delete directory without subpath access' => [
            'deleteDirectory',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_SUBPATH, 'foo'],
            'Access denied to access subpath at location "foo".',
        ];

        yield 'delete directory' => [
            'deleteDirectory',
            ['foo'],
            ContaoCorePermissions::USER_CAN_DELETE_RECURSIVELY,
            'Access denied to delete recursively.',
        ];

        yield 'create directory without subpath access' => [
            'createDirectory',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_SUBPATH, 'foo'],
            'Access denied to access subpath at location "foo".',
        ];

        yield 'create directory' => [
            'createDirectory',
            ['foo'],
            ContaoCorePermissions::USER_CAN_UPLOAD_FILES,
            'Access denied to upload files.',
        ];

        yield 'copy without source access' => [
            'copy',
            ['foo', 'bar'],
            [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH, 'foo'],
            'Access denied to access path at location "foo".',
        ];

        yield 'copy without path access' => [
            'copy',
            ['foo', 'bar'],
            [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH, 'bar'],
            'Access denied to access path at location "bar".',
        ];

        yield 'copy' => [
            'copy',
            ['foo', 'bar'],
            ContaoCorePermissions::USER_CAN_UPLOAD_FILES,
            'Access denied to upload files.',
        ];

        yield 'move without being able to access source' => [
            'move',
            ['foo', 'bar'],
            [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_SUBPATH, 'foo'],
            'Access denied to access subpath at location "foo".',
        ];

        yield 'move without being able to access destination' => [
            'move',
            ['foo', 'bar'],
            [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_SUBPATH, 'bar'],
            'Access denied to access subpath at location "bar".',
        ];

        yield 'move without being able to rename' => [
            'move',
            ['foo', 'bar'],
            ContaoCorePermissions::USER_CAN_RENAME_FILE,
            'Access denied to rename file.',
        ];

        yield 'get' => [
            'get',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH, 'foo'],
            'Access denied to access path at location "foo".',
        ];

        yield 'listContents' => [
            'listContents',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH, 'foo'],
            'Access denied to access path at location "foo".',
        ];

        yield 'getLastModified' => [
            'getLastModified',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH, 'foo'],
            'Access denied to access path at location "foo".',
        ];

        yield 'getFileSize' => [
            'getFileSize',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH, 'foo'],
            'Access denied to access path at location "foo".',
        ];

        yield 'getMimeType' => [
            'getMimeType',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH, 'foo'],
            'Access denied to access path at location "foo".',
        ];

        yield 'getExtraMetadata' => [
            'getExtraMetadata',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH, 'foo'],
            'Access denied to access path at location "foo".',
        ];

        yield 'setExtraMetadata' => [
            'setExtraMetadata',
            ['foo', new ExtraMetadata()],
            [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH, 'foo'],
            'Access denied to access path at location "foo".',
        ];

        yield 'generatePublicUri' => [
            'generatePublicUri',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH, 'foo'],
            'Access denied to access path at location "foo".',
        ];
    }

    #[DataProvider('provideInvalidPaths')]
    public function testDisallowsAccessForInvalidPaths(string $invalidPath, string $expectedMessage): void
    {
        $security = $this->createMock(Security::class);
        $security
            ->expects($this->never())
            ->method('isGranted')
        ;

        $filesystem = $this->createFilesystem(new FilesystemPermissionChecker($security, 'files'));

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage($expectedMessage);

        $filesystem->has($invalidPath);
    }

    public static function provideInvalidPaths(): iterable
    {
        yield 'relative path escaping boundary' => [
            '../foo',
            'Access denied to access path at location "../foo".',
        ];

        yield 'local path escaping boundary' => [
            './../',
            'Access denied to access path at location "./../".',
        ];

        yield 'absolute path' => [
            '/absolute/foo',
            'Access denied to access path at location "/absolute/foo".',
        ];
    }

    #[DataProvider('provideUuidOperations')]
    public function testChecksUuidsWithoutDisclosingTheResolvedPath(string $operation, string $permission, string $action): void
    {
        $uuid = Uuid::v4();

        $dbafs = $this->createMock(DbafsManager::class);
        $dbafs
            ->expects($this->once())
            ->method('resolveUuid')
            ->with($uuid, 'uploads')
            ->willReturn('photos/a.jpg')
        ;

        $security = $this->createMock(Security::class);
        $security
            ->expects($this->once())
            ->method('isGranted')
            ->with($permission, new PathReference('gallery', 'photos/a.jpg'))
            ->willReturn(false)
        ;

        $filesystem = new VirtualFilesystem(
            $this->createStub(MountManager::class),
            $dbafs,
            'uploads',
            permissionChecker: new FilesystemPermissionChecker($security, 'gallery'),
        );

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage(\sprintf('Access denied to access %s at location "%s".', $action, $uuid));

        $filesystem->$operation($uuid);
    }

    public static function provideUuidOperations(): iterable
    {
        yield ['read', ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH, 'path'];
        yield ['has', ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH, 'path'];
        yield ['resolveUuid', ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH, 'path'];
        yield ['delete', ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_SUBPATH, 'subpath'];
    }

    public function testAuthorizesAllChangeSetsBeforeApplyingAny(): void
    {
        $uuid = Uuid::v4();
        $manager = new DbafsManager($this->createStub(EventDispatcherInterface::class), $this->createStub(VirtualFilesystemRegistry::class), new CompositeMetadataValidator());
        $location = new MetadataChangeSet(new ExtraMetadata(), new ExtraMetadata()->withLocalized('location', 'en', 'Munich')->withLocalized('location', 'de', 'München'));
        $deletion = new MetadataChangeSet(new ExtraMetadata()->withLocalized('title', 'en', 'Title'), new ExtraMetadata());

        foreach (['uploads/photos' => $location, 'uploads' => $deletion] as $prefix => $changes) {
            $dbafs = $this->createMock(DbafsInterface::class);
            $dbafs
                ->method('getRecord')
                ->willReturn(new FilesystemItem(true, 'a.jpg', extraMetadata: $changes->before))
            ;
            $dbafs
                ->expects($this->once())
                ->method('computeExtraMetadataChangeSet')
                ->willReturn($changes)
            ;
            $dbafs
                ->expects($this->never())
                ->method('applyExtraMetadataChangeSet')
            ;

            if ('uploads/photos' === $prefix) {
                $dbafs
                    ->expects($this->once())
                    ->method('getPathFromUuid')
                    ->with($uuid)
                    ->willReturn('a.jpg')
                ;
            }

            $manager->register($dbafs, $prefix, $this->createStub(VirtualFilesystemInterface::class));
        }

        $reference = null;
        $user = $this->createStub(UserInterface::class);

        $security = $this->createMock(Security::class);
        $security
            ->expects($this->exactly(3))
            ->method('isGrantedForUser')
            ->with($user)
            ->willReturnCallback(
                function (UserInterface $user, string $attribute, mixed $subject) use (&$reference): bool {
                    if (ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH === $attribute) {
                        $this->assertInstanceOf(PathReference::class, $subject);
                        $this->assertSame('files', $subject->identity);
                        $this->assertSame('photos/a.jpg', $subject->path);

                        $reference = $subject;

                        return true;
                    }

                    $this->assertSame(ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA_FIELD, $attribute);
                    $this->assertInstanceOf(MetadataFieldReference::class, $subject);
                    $this->assertSame($reference, $subject->reference);

                    if ('location' === $subject->field) {
                        return true;
                    }

                    $this->assertSame('title', $subject->field);

                    return false;
                },
            )
        ;

        $filesystem = new VirtualFilesystem(
            $this->createStub(MountManager::class),
            $manager,
            'uploads',
            permissionChecker: new FilesystemPermissionChecker($security, 'files', $user),
        );

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage(\sprintf('Access denied to edit file metadata field at location "%s".', $uuid));

        $filesystem->setExtraMetadata($uuid, $location->after);
    }

    public function testChecksPermissionForSpecificUser(): void
    {
        $user = $this->createStub(UserInterface::class);

        $security = $this->createMock(Security::class);
        $security
            ->expects($this->once())
            ->method('isGrantedForUser')
            ->with($user, ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH, new PathReference('files', 'foo'))
            ->willReturn(true)
        ;

        $this->assertTrue(new FilesystemPermissionChecker($security, 'files', $user)->isGranted(ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH, new PathReference('files', 'foo')));
    }

    public function testDecoratingTheFilesystemPreservesPermissionChecks(): void
    {
        $storage = $this->createFilesystem(new FilesystemPermissionChecker($this->createStub(Security::class), 'files'));
        $checked = new DirectoryFilterVirtualFilesystem($storage, ['foo']);

        $this->assertFalse($checked->fileExists('other/a'));

        $this->expectException(AccessDeniedException::class);

        $checked->fileExists('foo/a');
    }

    public function testPermissionChecksPreserveReadOnlyAccess(): void
    {
        $security = $this->createStub(Security::class);
        $security
            ->method('isGranted')
            ->willReturn(true)
        ;

        $mounts = $this->createMock(MountManager::class);
        $mounts
            ->expects($this->once())
            ->method('read')
            ->with('files/example.txt')
            ->willReturn('example')
        ;

        $checked = new VirtualFilesystem(
            $mounts,
            $this->createStub(DbafsManager::class),
            'files',
            readonly: true,
            permissionChecker: new FilesystemPermissionChecker($security, 'files'),
        );

        $this->assertSame('example', $checked->read('example.txt'));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Tried to mutate a readonly filesystem instance.');

        $checked->write('example.txt', 'changed');
    }

    private function createFilesystem(FilesystemPermissionChecker $checker): VirtualFilesystem
    {
        return new VirtualFilesystem($this->createStub(MountManager::class), $this->createStub(DbafsManager::class), 'files', permissionChecker: $checker);
    }
}
