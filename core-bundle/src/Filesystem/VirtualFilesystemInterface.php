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

use Contao\CoreBundle\Filesystem\Dbafs\UnableToResolveUuidException;
use Contao\CoreBundle\Filesystem\PublicUri\Options;
use Psr\Http\Message\UriInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Items returned by get() and listContents() must reference the view that
 * returned them, including any decorators, via FilesystemItem::getReference().
 *
 * Decorators that change metadata must apply the same changes to direct metadata
 * queries and to items returned by get() and listContents(). Items may already
 * contain metadata or load it on demand.
 *
 * @experimental
 */
interface VirtualFilesystemInterface
{
    public const NONE = 0;

    public const BYPASS_DBAFS = 1 << 0;

    public const FORCE_SYNC = 1 << 1;

    /**
     * @throws VirtualFilesystemException
     */
    public function has(Uuid|string $location, int $accessFlags = self::NONE): bool;

    /**
     * @throws VirtualFilesystemException
     */
    public function fileExists(Uuid|string $location, int $accessFlags = self::NONE): bool;

    /**
     * @throws VirtualFilesystemException
     */
    public function directoryExists(Uuid|string $location, int $accessFlags = self::NONE): bool;

    /**
     * @throws VirtualFilesystemException
     * @throws UnableToResolveUuidException
     */
    public function read(Uuid|string $location): string;

    /**
     * Consumers may reopen a local file directly using the absolute path in the
     * stream metadata. Reading that file must yield the same bytes as reading the
     * returned stream.
     *
     * Attaching a read filter to a local file leaves the original path visible. To
     * transform the contents, return a stream such as php://temp containing the
     * transformed data or use a custom stream wrapper for lazy processing.
     *
     * @return resource
     *
     * @throws VirtualFilesystemException
     * @throws UnableToResolveUuidException
     */
    public function readStream(Uuid|string $location);

    /**
     * @throws VirtualFilesystemException
     * @throws UnableToResolveUuidException
     */
    public function write(Uuid|string $location, string $contents, array $options = []): void;

    /**
     * @param resource $contents
     *
     * @throws VirtualFilesystemException
     * @throws UnableToResolveUuidException
     */
    public function writeStream(Uuid|string $location, $contents, array $options = []): void;

    /**
     * @throws VirtualFilesystemException
     * @throws UnableToResolveUuidException
     */
    public function delete(Uuid|string $location): void;

    /**
     * @throws VirtualFilesystemException
     * @throws UnableToResolveUuidException
     */
    public function deleteDirectory(Uuid|string $location): void;

    /**
     * @throws VirtualFilesystemException
     * @throws UnableToResolveUuidException
     */
    public function createDirectory(Uuid|string $location, array $options = []): void;

    /**
     * @throws VirtualFilesystemException
     * @throws UnableToResolveUuidException
     */
    public function copy(Uuid|string $source, string $destination, array $options = []): void;

    /**
     * @throws VirtualFilesystemException
     * @throws UnableToResolveUuidException
     */
    public function move(Uuid|string $source, string $destination, array $options = []): void;

    /**
     * @throws VirtualFilesystemException
     * @throws UnableToResolveUuidException
     */
    public function get(Uuid|string $location, int $accessFlags = self::NONE): FilesystemItem|null;

    /**
     * Listing a directory exposes the names and basic attributes of all entries
     * visible in this view, including descendants when $deep is true. Contao checks
     * access to the requested directory once. Views must filter entries that should
     * remain hidden. Reading extra metadata checks access separately.
     *
     * @throws VirtualFilesystemException
     * @throws UnableToResolveUuidException
     */
    public function listContents(Uuid|string $location, bool $deep = false, int $accessFlags = self::NONE): FilesystemItemIterator;

    /**
     * @throws VirtualFilesystemException
     * @throws UnableToResolveUuidException
     */
    public function getLastModified(Uuid|string $location, int $accessFlags = self::NONE): int;

    /**
     * @throws VirtualFilesystemException
     * @throws UnableToResolveUuidException
     */
    public function getFileSize(Uuid|string $location, int $accessFlags = self::NONE): int;

    /**
     * @throws VirtualFilesystemException
     * @throws UnableToResolveUuidException
     */
    public function getMimeType(Uuid|string $location, int $accessFlags = self::NONE): string;

    /**
     * @throws VirtualFilesystemException
     * @throws UnableToResolveUuidException
     */
    public function getExtraMetadata(Uuid|string $location, int $accessFlags = self::NONE): ExtraMetadata;

    /**
     * Replaces all mapped metadata. Omitted fields are cleared. To change one field
     * and preserve the others, start with the current metadata:
     *
     *     $metadata = $filesystem->getExtraMetadata($location);
     *     $filesystem->setExtraMetadata($location, $metadata->with('importantPart', $part));
     *
     * @throws VirtualFilesystemException
     * @throws UnableToResolveUuidException
     * @throws InvalidMetadataException
     */
    public function setExtraMetadata(Uuid|string $location, ExtraMetadata $metadata): void;

    /**
     * @throws UnableToResolveUuidException
     */
    public function resolveUuid(Uuid $uuid): string;

    /**
     * @throws UnableToResolveUuidException
     */
    public function generatePublicUri(Uuid|string $location, Options|null $options = null): UriInterface|null;
}
