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

use Contao\CoreBundle\File\MetadataLocaleProvider;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsManager;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataChangeSet;
use Contao\CoreBundle\Filesystem\Dbafs\UnableToResolveUuidException;
use Contao\CoreBundle\Filesystem\PublicUri\Options;
use Contao\CoreBundle\Filesystem\Reference\PathReference;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\Filesystem\MetadataFieldReference;
use Psr\Http\Message\UriInterface;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Uid\Uuid;

/**
 * Use the VirtualFilesystem to access resources from mounted adapters and
 * registered DBAFS instances. The class can be instantiated with a path prefix
 * (e.g. "assets/images") to get a different root and/or as a readonly view to
 * prevent accidental mutations.
 *
 * Pass a permission checker to enforce access checks for the current user or a
 * specific user. Voters receive paths relative to the filesystem root.
 *
 * In each method you can either pass in a path (string) or an Uuid object to
 * target resources. For operations that can be short-circuited via a DBAFS, you
 * can optionally set access flags to bypass the DBAFS or to force a (partial)
 * synchronization beforehand.
 *
 * @see Uuid
 *
 * @experimental
 */
class VirtualFilesystem implements VirtualFilesystemInterface
{
    /**
     * @internal Use the "contao.filesystem.virtual_factory" service to create new instances.
     */
    public function __construct(
        private readonly MountManager $mountManager,
        private readonly DbafsManager $dbafsManager,
        private readonly string $prefix = '',
        private readonly bool $readonly = false,
        private readonly MetadataLocaleProvider|null $localeProvider = null,
        private readonly FilesystemPermissionChecker|null $permissionChecker = null,
    ) {
    }

    /**
     * @internal Use storage-relative paths with VirtualFilesystemInterface instead.
     * This method will be removed in a future version.
     */
    public function getPrefix(): string
    {
        return $this->prefix;
    }

    public function isReadOnly(): bool
    {
        return $this->readonly;
    }

    public function has(Uuid|string $location, int $accessFlags = self::NONE): bool
    {
        return $this->checkResourceExists($location, $accessFlags, 'has');
    }

    public function fileExists(Uuid|string $location, int $accessFlags = self::NONE): bool
    {
        return $this->checkResourceExists($location, $accessFlags, 'fileExists');
    }

    public function directoryExists(Uuid|string $location, int $accessFlags = self::NONE): bool
    {
        return $this->checkResourceExists($location, $accessFlags, 'directoryExists');
    }

    public function read(Uuid|string $location): string
    {
        return $this->mountManager->read($this->resolve($location));
    }

    public function readStream(Uuid|string $location)
    {
        return $this->mountManager->readStream($this->resolve($location));
    }

    public function write(Uuid|string $location, string $contents, array $options = []): void
    {
        $this->ensureNotReadonly();

        $path = $this->resolve($location, ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_SUBPATH);
        $this->permissionChecker?->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_UPLOAD_FILES);

        $this->mountManager->write($path, $contents, $options);
        $this->dbafsManager->sync($path);
    }

    public function writeStream(Uuid|string $location, $contents, array $options = []): void
    {
        $this->ensureNotReadonly();

        FilesystemUtil::assertIsResource($contents);

        $path = $this->resolve($location, ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_SUBPATH);
        $this->permissionChecker?->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_UPLOAD_FILES);

        $this->mountManager->writeStream($path, $contents, $options);
        $this->dbafsManager->sync($path);
    }

    public function delete(Uuid|string $location): void
    {
        $this->ensureNotReadonly();

        $path = $this->resolve($location, ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_SUBPATH);
        $this->permissionChecker?->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_DELETE_FILE);

        $this->mountManager->delete($path);
        $this->dbafsManager->sync($path);
    }

    public function deleteDirectory(Uuid|string $location): void
    {
        $this->ensureNotReadonly();

        $path = $this->resolve($location, ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_SUBPATH);
        $this->permissionChecker?->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_DELETE_RECURSIVELY);

        $this->mountManager->deleteDirectory($path);
        $this->dbafsManager->sync($path);
    }

    public function createDirectory(Uuid|string $location, array $options = []): void
    {
        $this->ensureNotReadonly();

        $path = $this->resolve($location, ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_SUBPATH);
        $this->permissionChecker?->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_UPLOAD_FILES);

        $this->mountManager->createDirectory($path, $options);
        $this->dbafsManager->sync($path);
    }

    public function copy(Uuid|string $source, string $destination, array $options = []): void
    {
        $this->ensureNotReadonly();

        $pathFrom = $this->resolve($source);
        $pathTo = $this->resolve($destination);
        $this->permissionChecker?->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_UPLOAD_FILES);

        $this->mountManager->copy($pathFrom, $pathTo, $options);
        $this->dbafsManager->sync($pathFrom, $pathTo);
    }

    public function move(Uuid|string $source, string $destination, array $options = []): void
    {
        $this->ensureNotReadonly();

        $pathFrom = $this->resolve($source, ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_SUBPATH);
        $pathTo = $this->resolve($destination, ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_SUBPATH);
        $this->permissionChecker?->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_RENAME_FILE);

        $this->mountManager->move($pathFrom, $pathTo, $options);
        $this->dbafsManager->sync($pathFrom, $pathTo);
    }

    public function get(Uuid|string $location, int $accessFlags = self::NONE): FilesystemItem|null
    {
        $path = $this->resolve($location);
        $relativePath = Path::makeRelative($path, $this->prefix);

        if ($accessFlags & self::FORCE_SYNC) {
            $this->dbafsManager->sync($path);
            $accessFlags &= ~self::FORCE_SYNC;
        }

        if ($this->existsAtPath($path, $accessFlags, 'fileExists')) {
            return new FilesystemItem(
                true,
                $relativePath,
                fn () => $this->getLastModified($relativePath, $accessFlags),
                fn () => $this->getFileSize($relativePath, $accessFlags),
                fn () => $this->getMimeType($relativePath, $accessFlags),
                fn () => $this->getExtraMetadata($relativePath, $accessFlags),
                $accessFlags & self::BYPASS_DBAFS ? null : fn () => $this->dbafsManager->getUuid($path, $this->prefix),
                $this,
            );
        }

        if ($this->existsAtPath($path, $accessFlags, 'directoryExists')) {
            return new FilesystemItem(
                false,
                $relativePath,
                null,
                null,
                null,
                fn () => $this->getExtraMetadata($relativePath, $accessFlags),
                $accessFlags & self::BYPASS_DBAFS ? null : fn () => $this->dbafsManager->getUuid($path, $this->prefix),
                $this,
            );
        }

        return null;
    }

    public function listContents(Uuid|string $location, bool $deep = false, int $accessFlags = self::NONE): FilesystemItemIterator
    {
        $path = $this->resolve($location);

        if ($accessFlags & self::FORCE_SYNC) {
            $this->dbafsManager->sync($path);
            $accessFlags &= ~self::FORCE_SYNC;
        }

        return new FilesystemItemIterator($this->doListContents($path, $deep, $accessFlags));
    }

    public function getLastModified(Uuid|string $location, int $accessFlags = self::NONE): int
    {
        $path = $this->resolve($location);

        if ($accessFlags & self::FORCE_SYNC) {
            $this->dbafsManager->sync($path);
        }

        if (!($accessFlags & self::BYPASS_DBAFS) && null !== ($lastModified = $this->dbafsManager->getLastModified($path))) {
            return $lastModified;
        }

        return $this->mountManager->getLastModified($path);
    }

    public function getFileSize(Uuid|string $location, int $accessFlags = self::NONE): int
    {
        $path = $this->resolve($location);

        if ($accessFlags & self::FORCE_SYNC) {
            $this->dbafsManager->sync($path);
        }

        if (!($accessFlags & self::BYPASS_DBAFS) && null !== ($fileSize = $this->dbafsManager->getFileSize($path))) {
            return $fileSize;
        }

        return $this->mountManager->getFileSize($path);
    }

    public function getMimeType(Uuid|string $location, int $accessFlags = self::NONE): string
    {
        $path = $this->resolve($location);

        if ($accessFlags & self::FORCE_SYNC) {
            $this->dbafsManager->sync($path);
        }

        if (!($accessFlags & self::BYPASS_DBAFS) && null !== ($mimeType = $this->dbafsManager->getMimeType($path))) {
            return $mimeType;
        }

        return $this->mountManager->getMimeType($path);
    }

    public function getExtraMetadata(Uuid|string $location, int $accessFlags = self::NONE): ExtraMetadata
    {
        $path = $this->resolve($location);

        if ($accessFlags & self::FORCE_SYNC) {
            $this->dbafsManager->sync($path);
        }

        if ($accessFlags & self::BYPASS_DBAFS) {
            return new ExtraMetadata();
        }

        return $this->dbafsManager
            ->getExtraMetadata($path)
            ->withDefaultLocales($this->localeProvider?->getLocales() ?? [])
        ;
    }

    public function setExtraMetadata(Uuid|string $location, ExtraMetadata $metadata): void
    {
        $this->ensureNotReadonly();

        [$path, $reference] = $this->resolveWithReference($location, ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH);
        $beforeApply = null;

        if (null !== $reference) {
            $beforeApply = function (MetadataChangeSet $changeSet) use ($reference, $location): void {
                foreach (array_unique(array_column($changeSet->changes, 'field')) as $field) {
                    $this->permissionChecker->denyAccessUnlessGranted(
                        ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA_FIELD,
                        new MetadataFieldReference($reference, $field),
                        $location,
                    );
                }
            };
        }

        $this->dbafsManager->setExtraMetadata($path, $metadata->withDefaultLocales([]), $beforeApply);
    }

    public function resolveUuid(Uuid $uuid): string
    {
        $path = $this->dbafsManager->resolveUuid($uuid, $this->prefix);

        if ($this->permissionChecker) {
            $this->checkPathPermission(ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH, $path, $uuid);
        }

        return $path;
    }

    public function generatePublicUri(Uuid|string $location, Options|null $options = null): UriInterface|null
    {
        $path = $this->resolve($location);

        return $this->mountManager->generatePublicUri($path, $options);
    }

    /**
     * @param 'fileExists'|'directoryExists'|'has' $method
     *
     * @throws VirtualFilesystemException
     */
    private function checkResourceExists(Uuid|string $location, int $accessFlags, string $method): bool
    {
        if ($location instanceof Uuid) {
            if ($accessFlags & self::BYPASS_DBAFS) {
                throw new \LogicException('Cannot use a UUID in combination with VirtualFilesystem::BYPASS_DBAFS to check if a resource exists.');
            }

            try {
                $this->resolveUuid($location);
            } catch (UnableToResolveUuidException) {
                return false;
            }

            // Do not care about VirtualFilesystem::FORCE_SYNC at this point as the resource
            // was already found.

            return true;
        }

        return $this->existsAtPath($this->resolve($location), $accessFlags, $method);
    }

    /**
     * @param 'fileExists'|'directoryExists'|'has' $method
     */
    private function existsAtPath(string $path, int $accessFlags, string $method): bool
    {
        if ($accessFlags & self::FORCE_SYNC) {
            $this->dbafsManager->sync($path);
        }

        if (!($accessFlags & self::BYPASS_DBAFS) && $this->dbafsManager->match($path)) {
            return $this->dbafsManager->$method($path);
        }

        return 'has' === $method
            ? $this->mountManager->fileExists($path) || $this->mountManager->directoryExists($path)
            : $this->mountManager->$method($path);
    }

    /**
     * @return \Generator<FilesystemItem>
     */
    private function doListContents(string $path, bool $deep, int $accessFlags): \Generator
    {
        // Read from DBAFS but enhance result with file metadata on demand
        if (!($accessFlags & self::BYPASS_DBAFS) && $this->dbafsManager->match($path)) {
            foreach ($this->dbafsManager->listContents($path, $deep) as $item) {
                $path = $item->getPath();

                $item = $item
                    ->withPath($relativePath = Path::makeRelative($path, $this->prefix))
                    ->withStorage($this)
                    ->withExtraMetadata(fn () => $this->getExtraMetadata($relativePath, $accessFlags))
                    ->withUuid(fn () => $this->dbafsManager->getUuid($path, $this->prefix))
                ;

                if (!$item->isFile()) {
                    yield $item;

                    continue;
                }

                yield $item->withMetadataIfNotDefined(
                    fn () => $this->mountManager->getLastModified($path),
                    fn () => $this->mountManager->getFileSize($path),
                    fn () => $this->mountManager->getMimeType($path),
                );
            }

            return;
        }

        // Read from adapter, but enhance result with extra metadata on demand
        foreach ($this->mountManager->listContents($path, $deep) as $item) {
            $path = $item->getPath();

            // Detect paths with non-UTF-8 characters
            if (1 !== preg_match('//u', $path)) {
                throw VirtualFilesystemException::encounteredInvalidPath($path);
            }

            yield $item
                ->withPath($relativePath = Path::makeRelative($path, $this->prefix))
                ->withStorage($this)
                ->withExtraMetadata(fn () => $this->getExtraMetadata($relativePath, $accessFlags))
                ->withUuid($accessFlags & self::BYPASS_DBAFS ? null : fn () => $this->dbafsManager->getUuid($path, $this->prefix))
            ;
        }
    }

    private function resolve(Uuid|string $location, string $permission = ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH): string
    {
        return $this->resolveWithReference($location, $permission)[0];
    }

    /**
     * @return array{string, PathReference|null} The mount path and the reference used for permission checks
     */
    private function resolveWithReference(Uuid|string $location, string $permission): array
    {
        $path = $location instanceof Uuid ? $this->dbafsManager->resolveUuid($location, $this->prefix) : $location;

        if ($this->permissionChecker) {
            $reference = $this->checkPathPermission($permission, $path, $location);

            return [Path::join($this->prefix, $reference->path), $reference];
        }

        $path = Path::canonicalize($path);

        if (Path::isAbsolute($path)) {
            throw new \OutOfBoundsException(\sprintf('Virtual filesystem path "%s" cannot be absolute.', $path));
        }

        if (str_starts_with($path, '..')) {
            throw new \OutOfBoundsException(\sprintf('Virtual filesystem path "%s" must not escape the filesystem boundary.', $path));
        }

        return [Path::join($this->prefix, $path), null];
    }

    private function checkPathPermission(string $permission, string $path, Uuid|string $location): PathReference
    {
        try {
            $reference = new PathReference($this->permissionChecker->identity, Path::canonicalize($path));
        } catch (\InvalidArgumentException) {
            $this->permissionChecker->denyAccess($permission, $location);
        }

        $this->permissionChecker->denyAccessUnlessGranted($permission, $reference, $location);

        return $reference;
    }

    private function ensureNotReadonly(): void
    {
        if ($this->readonly) {
            throw new \LogicException('Tried to mutate a readonly filesystem instance.');
        }
    }
}
