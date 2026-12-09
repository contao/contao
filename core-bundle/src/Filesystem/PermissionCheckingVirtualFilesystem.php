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
 * be used with any virtual filesystem with a known prefix in the file tree.
 *
 * @internal
 */
class PermissionCheckingVirtualFilesystem extends AbstractVirtualFilesystemDecorator
{
    public function __construct(
        VirtualFilesystemInterface $virtualFilesystem,
        private readonly Security $security,
        private readonly UserInterface|null $user = null,
        private readonly string $prefix = '',
    ) {
        parent::__construct($virtualFilesystem);
    }

    public function has(Uuid|string $location, int $accessFlags = VirtualFilesystemInterface::NONE): bool
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);

        return parent::has($location, $accessFlags);
    }

    public function fileExists(Uuid|string $location, int $accessFlags = VirtualFilesystemInterface::NONE): bool
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);

        return parent::fileExists($location, $accessFlags);
    }

    public function directoryExists(Uuid|string $location, int $accessFlags = VirtualFilesystemInterface::NONE): bool
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);

        return parent::directoryExists($location, $accessFlags);
    }

    public function read(Uuid|string $location): string
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);

        return parent::read($location);
    }

    public function readStream(Uuid|string $location)
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);

        return parent::readStream($location);
    }

    public function write(Uuid|string $location, string $contents, array $options = []): void
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_SUBPATH, $location);
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_UPLOAD_FILES);

        parent::write($location, $contents, $options);
    }

    public function writeStream(Uuid|string $location, $contents, array $options = []): void
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_SUBPATH, $location);
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_UPLOAD_FILES);

        parent::writeStream($location, $contents, $options);
    }

    public function delete(Uuid|string $location): void
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_SUBPATH, $location);
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_DELETE_FILE);

        parent::delete($location);
    }

    public function deleteDirectory(Uuid|string $location): void
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_SUBPATH, $location);
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_DELETE_RECURSIVELY);

        parent::deleteDirectory($location);
    }

    public function createDirectory(Uuid|string $location, array $options = []): void
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_SUBPATH, $location);
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_UPLOAD_FILES);

        parent::createDirectory($location, $options);
    }

    public function copy(Uuid|string $source, string $destination, array $options = []): void
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $destination);
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_UPLOAD_FILES);

        parent::copy($source, $destination, $options);
    }

    public function move(Uuid|string $source, string $destination, array $options = []): void
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_SUBPATH, $source);
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_SUBPATH, $destination);
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_RENAME_FILE);

        parent::move($source, $destination, $options);
    }

    public function get(Uuid|string $location, int $accessFlags = VirtualFilesystemInterface::NONE): FilesystemItem|null
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);

        return parent::get($location, $accessFlags);
    }

    public function listContents(Uuid|string $location, bool $deep = false, int $accessFlags = VirtualFilesystemInterface::NONE): FilesystemItemIterator
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);

        return parent::listContents($location, $deep, $accessFlags);
    }

    public function getLastModified(Uuid|string $location, int $accessFlags = VirtualFilesystemInterface::NONE): int
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);

        return parent::getLastModified($location, $accessFlags);
    }

    public function getFileSize(Uuid|string $location, int $accessFlags = VirtualFilesystemInterface::NONE): int
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);

        return parent::getFileSize($location, $accessFlags);
    }

    public function getMimeType(Uuid|string $location, int $accessFlags = VirtualFilesystemInterface::NONE): string
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);

        return parent::getMimeType($location, $accessFlags);
    }

    public function getExtraMetadata(Uuid|string $location, int $accessFlags = VirtualFilesystemInterface::NONE): ExtraMetadata
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);

        return parent::getExtraMetadata($location, $accessFlags);
    }

    public function setExtraMetadata(Uuid|string $location, ExtraMetadata $metadata): void
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);

        parent::setExtraMetadata($location, $metadata);
    }

    public function generatePublicUri(Uuid|string $location, Options|null $options = null): UriInterface|null
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);

        return parent::generatePublicUri($location, $options);
    }

    public function canAccessLocation(Uuid|string $location): bool
    {
        return $this->canAccess(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $location);
    }

    private function denyAccessUnlessGranted(string $attribute, Uuid|string|null $location = null): void
    {
        $isGranted = null === $location ? $this->isGranted($attribute) : $this->canAccess($attribute, $location);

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
        $exception->setSubject($location);

        throw $exception;
    }

    private function canAccess(string $attribute, Uuid|string $location): bool
    {
        $path = Path::canonicalize($location instanceof Uuid ? parent::resolveUuid($location) : $location);

        // Reject locations that cannot be represented as paths relative to the root storage
        if (Path::isAbsolute($path) || str_starts_with($path, '..')) {
            return false;
        }

        return $this->isGranted($attribute, Path::join($this->prefix, $path));
    }

    private function isGranted(string $attribute, mixed $subject = null): bool
    {
        if (!$this->user) {
            return $this->security->isGranted($attribute, $subject);
        }

        return $this->security->isGrantedForUser($this->user, $attribute, $subject);
    }
}
