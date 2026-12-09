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
     * If an item is returned, its getStorage() must return $this. Decorators can
     * rebind forwarded items with $item->withStorage($this).
     *
     * @throws VirtualFilesystemException
     * @throws UnableToResolveUuidException
     */
    public function get(Uuid|string $location, int $accessFlags = self::NONE): FilesystemItem|null;

    /**
     * Every item yielded by the iterator must return $this from getStorage().
     * Decorators can rebind forwarded items with $item->withStorage($this).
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
     * @throws VirtualFilesystemException
     * @throws UnableToResolveUuidException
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
