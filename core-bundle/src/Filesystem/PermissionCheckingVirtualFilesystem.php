<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Filesystem;

use Contao\CoreBundle\Exception\AccessDeniedException;
use Contao\CoreBundle\Filesystem\PublicUri\Options;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Psr\Http\Message\UriInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

/**
 * This decorator adds security checks to all methods accessing resources and can
 * be used with any Contao\CoreBundle\Filesystem\VirtualFilesystem implementation.
 *
 * @internal
 */
class PermissionCheckingVirtualFilesystem implements VirtualFilesystemInterface
{
    /**
     * @phpstan-use VirtualFilesystemDecoratorTrait<VirtualFilesystemInterface>
     */
    use VirtualFilesystemDecoratorTrait {
        get as private getWithStorage;
        listContents as private listContentsWithStorage;
    }

    public function __construct(
        VirtualFilesystemInterface $virtualFilesystem,
        private readonly Security $security,
        private readonly string $voterPathPrefix,
        private readonly UserInterface|null $user = null,
    ) {
        $this->inner = $virtualFilesystem;
    }

    public function has(Uuid|string $location, int $accessFlags = VirtualFilesystemInterface::NONE): bool
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);

        return $this->inner->has($location, $accessFlags);
    }

    public function fileExists(Uuid|string $location, int $accessFlags = VirtualFilesystemInterface::NONE): bool
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);

        return $this->inner->fileExists($location, $accessFlags);
    }

    public function directoryExists(Uuid|string $location, int $accessFlags = VirtualFilesystemInterface::NONE): bool
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);

        return $this->inner->directoryExists($location, $accessFlags);
    }

    public function read(Uuid|string $location): string
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);

        return $this->inner->read($location);
    }

    public function readStream(Uuid|string $location)
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);

        return $this->inner->readStream($location);
    }

    public function write(Uuid|string $location, string $contents, array $options = []): void
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_SUBPATH, $location);
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_UPLOAD_FILES);

        $this->inner->write($location, $contents, $options);
    }

    public function writeStream(Uuid|string $location, $contents, array $options = []): void
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_SUBPATH, $location);
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_UPLOAD_FILES);

        $this->inner->writeStream($location, $contents, $options);
    }

    public function delete(Uuid|string $location): void
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_SUBPATH, $location);
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_DELETE_FILE);

        $this->inner->delete($location);
    }

    public function deleteDirectory(Uuid|string $location): void
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_SUBPATH, $location);
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_DELETE_RECURSIVELY);

        $this->inner->deleteDirectory($location);
    }

    public function createDirectory(Uuid|string $location, array $options = []): void
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_SUBPATH, $location);
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_UPLOAD_FILES);

        $this->inner->createDirectory($location, $options);
    }

    public function copy(Uuid|string $source, string $destination, array $options = []): void
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $destination);
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_UPLOAD_FILES);

        $this->inner->copy($source, $destination, $options);
    }

    public function move(Uuid|string $source, string $destination, array $options = []): void
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_SUBPATH, $source);
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_SUBPATH, $destination);
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_RENAME_FILE);

        $this->inner->move($source, $destination, $options);
    }

    public function get(Uuid|string $location, int $accessFlags = VirtualFilesystemInterface::NONE): FilesystemItem|null
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);

        return $this->getWithStorage($location, $accessFlags);
    }

    public function listContents(Uuid|string $location, bool $deep = false, int $accessFlags = VirtualFilesystemInterface::NONE): FilesystemItemIterator
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);

        return $this->listContentsWithStorage($location, $deep, $accessFlags);
    }

    public function getLastModified(Uuid|string $location, int $accessFlags = VirtualFilesystemInterface::NONE): int
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);

        return $this->inner->getLastModified($location, $accessFlags);
    }

    public function getFileSize(Uuid|string $location, int $accessFlags = VirtualFilesystemInterface::NONE): int
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);

        return $this->inner->getFileSize($location, $accessFlags);
    }

    public function getMimeType(Uuid|string $location, int $accessFlags = VirtualFilesystemInterface::NONE): string
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);

        return $this->inner->getMimeType($location, $accessFlags);
    }

    public function getExtraMetadata(Uuid|string $location, int $accessFlags = VirtualFilesystemInterface::NONE): ExtraMetadata
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);

        return $this->inner->getExtraMetadata($location, $accessFlags);
    }

    public function setExtraMetadata(Uuid|string $location, ExtraMetadata $metadata): void
    {
        $path = $location instanceof Uuid ? $this->inner->resolveUuid($location) : $location;
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $path);

        $update = new MetadataUpdate(Path::join($this->voterPathPrefix, $path), $this->inner->getExtraMetadata($path), $metadata);
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA, $update->path, $update);

        $this->inner->setExtraMetadata($location, $metadata);
    }

    public function generatePublicUri(Uuid|string $location, Options|null $options = null): UriInterface|null
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);

        return $this->inner->generatePublicUri($location, $options);
    }

    public function canAccessLocation(Uuid|string $location): bool
    {
        return $this->canAccess(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);
    }

    private function denyAccessUnlessGranted(string $attribute, Uuid|string|null $location = null, object|null $subject = null): void
    {
        $isGranted = null === $location || null !== $subject
            ? $this->isGranted($attribute, $subject)
            : $this->canAccess($attribute, $location);

        if ($isGranted) {
            return;
        }

        $permission = array_flip(new \ReflectionClass(ContaoCorePermissions::class)->getConstants())[$attribute];
        $action = strtolower(str_replace('_', ' ', substr($permission, 9)));

        if (null === $location) {
            $message = \sprintf('Access denied to %s.', $action);
        } else {
            $message = \sprintf('Access denied to %s at location "%s".', $action, $location);
        }

        $exception = new AccessDeniedException($message);
        $exception->setAttributes($attribute);
        $exception->setSubject($subject ?? $location);

        throw $exception;
    }

    private function canAccess(string $attribute, Uuid|string $location): bool
    {
        $path = $location instanceof Uuid
            ? Path::canonicalize($this->inner->resolveUuid($location))
            : Path::canonicalize($location);

        // Deny access for resources where we cannot generate a meaningful root storage
        // relative path.
        if (Path::isAbsolute($path) || str_starts_with($path, '..')) {
            return false;
        }

        // Translate storage path into voter path
        $voterPath = Path::join($this->voterPathPrefix, $path);

        return $this->isGranted($attribute, $voterPath);
    }

    private function isGranted(string $attribute, mixed $subject = null): bool
    {
        if (!$this->user) {
            return $this->security->isGranted($attribute, $subject);
        }

        return $this->security->isGrantedForUser($this->user, $attribute, $subject);
    }
}
