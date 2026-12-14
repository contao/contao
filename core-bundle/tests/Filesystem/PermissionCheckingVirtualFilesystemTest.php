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
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Filesystem\FilesystemItem;
use Contao\CoreBundle\Filesystem\FilesystemItemIterator;
use Contao\CoreBundle\Filesystem\MetadataUpdate;
use Contao\CoreBundle\Filesystem\PermissionCheckingVirtualFilesystem;
use Contao\CoreBundle\Filesystem\VirtualFilesystemDecoratorTrait;
use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

class PermissionCheckingVirtualFilesystemTest extends TestCase
{
    public function testDecoratorsBindReturnedItemsToThemselves(): void
    {
        $storage = $this->createStub(VirtualFilesystemInterface::class);
        $item = new FilesystemItem(true, 'example.jpg', storage: $storage);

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

        $security = $this->createStub(Security::class);
        $security
            ->method('isGranted')
            ->willReturn(true)
        ;

        $permissionCheckingStorage = new PermissionCheckingVirtualFilesystem($decorator, $security, 'files');

        foreach ([$decorator, $permissionCheckingStorage] as $decoratedStorage) {
            $this->assertSame($decoratedStorage, $decoratedStorage->get('example.jpg')->getStorage());
            $this->assertSame($decoratedStorage, $decoratedStorage->listContents('')->toArray()[0]->getStorage());
        }

        $this->assertSame($storage, $item->getStorage());
    }

    #[DataProvider('provideOperationsThatShouldBeDenied')]
    public function testDeniesAccess(string $operation, array $arguments, array|string $permissionToDeny, string $exception): void
    {
        $filesStorage = $this->createStub(VirtualFilesystemInterface::class);

        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker
            ->method('isGranted')
            ->willReturnCallback(
                static function (string $attribute, mixed $subject) use ($permissionToDeny): bool {
                    $permissionToDeny = (array) $permissionToDeny;

                    if ($attribute !== $permissionToDeny[0]) {
                        return true;
                    }

                    return null !== ($permissionToDeny[1] ?? null) && $subject !== $permissionToDeny[1];
                },
            )
        ;

        $container = new Container();
        $container->set('security.authorization_checker', $authorizationChecker);

        $permissionCheckingVirtualFilesystem = new PermissionCheckingVirtualFilesystem(
            $filesStorage,
            new Security($container),
            'files',
        );

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage($exception);

        $permissionCheckingVirtualFilesystem->$operation(...$arguments);
    }

    #[DataProvider('provideMetadataLocations')]
    public function testChecksMetadataUpdateForSpecificUser(Uuid|string $location): void
    {
        $current = new ExtraMetadata(['custom' => 'previous']);
        $metadata = new ExtraMetadata(['custom' => 'value']);
        $user = $this->createStub(UserInterface::class);

        $storage = $this->createMock(VirtualFilesystemInterface::class);
        $storage
            ->method('resolveUuid')
            ->willReturn('folder/../image.jpg')
        ;
        $storage
            ->expects($this->once())
            ->method('getExtraMetadata')
            ->willReturn($current)
        ;
        $storage
            ->expects($this->never())
            ->method('setExtraMetadata')
        ;

        $security = $this->createMock(Security::class);
        $security
            ->expects($this->exactly(2))
            ->method('isGrantedForUser')
            ->willReturnCallback(
                function (UserInterface $subjectUser, string $attribute, mixed $subject) use ($user, $current, $metadata): bool {
                    $this->assertSame($user, $subjectUser);

                    if (ContaoCorePermissions::USER_CAN_ACCESS_PATH === $attribute) {
                        $this->assertSame('custom/root/image.jpg', $subject);

                        return true;
                    }

                    $this->assertSame(ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA, $attribute);
                    $this->assertInstanceOf(MetadataUpdate::class, $subject);
                    $this->assertSame('custom/root/image.jpg', $subject->path);
                    $this->assertSame($current, $subject->current);
                    $this->assertSame($metadata, $subject->proposed);

                    return false;
                },
            )
        ;

        $this->expectException(AccessDeniedException::class);

        new PermissionCheckingVirtualFilesystem($storage, $security, 'custom/root', $user)->setExtraMetadata($location, $metadata);
    }

    public static function provideMetadataLocations(): iterable
    {
        yield 'path' => ['folder/../image.jpg'];
        yield 'UUID' => [Uuid::fromString('171bb68d-0094-4f6c-88f5-9b83c0d01521')];
    }

    public static function provideOperationsThatShouldBeDenied(): iterable
    {
        $resource = tmpfile();
        fclose($resource);

        yield 'has' => [
            'has',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_PATH, 'files/foo'],
            'Access denied to access path at location "foo".',
        ];

        yield 'has with un-normalized path' => [
            'has',
            ['foo/../bar'],
            [ContaoCorePermissions::USER_CAN_ACCESS_PATH, 'files/bar'],
            'Access denied to access path at location "foo/../bar".',
        ];

        yield 'fileExists' => [
            'fileExists',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_PATH, 'files/foo'],
            'Access denied to access path at location "foo".',
        ];

        yield 'directoryExists' => [
            'directoryExists',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_PATH, 'files/foo'],
            'Access denied to access path at location "foo".',
        ];

        yield 'read' => [
            'read',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_PATH, 'files/foo'],
            'Access denied to access path at location "foo".',
        ];

        yield 'readStream' => [
            'readStream',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_PATH, 'files/foo'],
            'Access denied to access path at location "foo".',
        ];

        yield 'write without subpath access' => [
            'write',
            ['foo', ''],
            [ContaoCorePermissions::USER_CAN_ACCESS_SUBPATH, 'files/foo'],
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
            ['foo', $resource],
            [ContaoCorePermissions::USER_CAN_ACCESS_SUBPATH, 'files/foo'],
            'Access denied to access subpath at location "foo".',
        ];

        yield 'write stream' => [
            'writeStream',
            ['foo', $resource],
            ContaoCorePermissions::USER_CAN_UPLOAD_FILES,
            'Access denied to upload files.',
        ];

        yield 'delete without subpath access' => [
            'delete',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_SUBPATH, 'files/foo'],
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
            [ContaoCorePermissions::USER_CAN_ACCESS_SUBPATH, 'files/foo'],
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
            [ContaoCorePermissions::USER_CAN_ACCESS_SUBPATH, 'files/foo'],
            'Access denied to access subpath at location "foo".',
        ];

        yield 'create directory' => [
            'createDirectory',
            ['foo'],
            ContaoCorePermissions::USER_CAN_UPLOAD_FILES,
            'Access denied to upload files.',
        ];

        yield 'copy without path access' => [
            'copy',
            ['foo', 'bar'],
            [ContaoCorePermissions::USER_CAN_ACCESS_PATH, 'files/bar'],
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
            [ContaoCorePermissions::USER_CAN_ACCESS_SUBPATH, 'files/foo'],
            'Access denied to access subpath at location "foo".',
        ];

        yield 'move without being able to access destination' => [
            'move',
            ['foo', 'bar'],
            [ContaoCorePermissions::USER_CAN_ACCESS_SUBPATH, 'files/bar'],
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
            [ContaoCorePermissions::USER_CAN_ACCESS_PATH, 'files/foo'],
            'Access denied to access path at location "foo".',
        ];

        yield 'listContents' => [
            'listContents',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_PATH, 'files/foo'],
            'Access denied to access path at location "foo".',
        ];

        yield 'getLastModified' => [
            'getLastModified',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_PATH, 'files/foo'],
            'Access denied to access path at location "foo".',
        ];

        yield 'getFileSize' => [
            'getFileSize',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_PATH, 'files/foo'],
            'Access denied to access path at location "foo".',
        ];

        yield 'getMimeType' => [
            'getMimeType',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_PATH, 'files/foo'],
            'Access denied to access path at location "foo".',
        ];

        yield 'getExtraMetadata' => [
            'getExtraMetadata',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_PATH, 'files/foo'],
            'Access denied to access path at location "foo".',
        ];

        yield 'setExtraMetadata' => [
            'setExtraMetadata',
            ['foo', new ExtraMetadata()],
            [ContaoCorePermissions::USER_CAN_ACCESS_PATH, 'files/foo'],
            'Access denied to access path at location "foo".',
        ];

        yield 'generatePublicUri' => [
            'generatePublicUri',
            ['foo'],
            [ContaoCorePermissions::USER_CAN_ACCESS_PATH, 'files/foo'],
            'Access denied to access path at location "foo".',
        ];
    }

    #[DataProvider('provideInvalidPaths')]
    public function testDisallowsAccessForInvalidPaths(string $invalidPath, string $expectedMessage): void
    {
        $permissionCheckingVirtualFilesystem = new PermissionCheckingVirtualFilesystem(
            $this->createStub(VirtualFilesystemInterface::class),
            $this->createStub(Security::class),
            'files',
        );

        $this->assertFalse($permissionCheckingVirtualFilesystem->canAccessLocation($invalidPath));

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage($expectedMessage);

        $permissionCheckingVirtualFilesystem->has($invalidPath);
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

    public function testChecksPermissionForSpecificUser(): void
    {
        $user = $this->createStub(UserInterface::class);

        $filesStorage = $this->createStub(VirtualFilesystemInterface::class);

        $security = $this->createMock(Security::class);
        $security
            ->expects($this->once())
            ->method('isGrantedForUser')
            ->with($user, ContaoCorePermissions::USER_CAN_ACCESS_PATH, 'files/foo')
            ->willReturn(true)
        ;

        $permissionCheckingVirtualFilesystem = new PermissionCheckingVirtualFilesystem(
            $filesStorage,
            $security,
            'files',
            $user,
        );

        $this->assertTrue($permissionCheckingVirtualFilesystem->canAccessLocation('foo'));
    }
}
