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

use Contao\CoreBundle\Filesystem\PublicUri\Options;
use Psr\Http\Message\UriInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Use this trait in a class implementing VirtualFilesystemInterface and assign
 * the decorated filesystem to $this->inner in the constructor. By default, each
 * operation delegates to the inner filesystem.
 *
 * Leave get() and listContents() in place. After decorateItem() runs, they bind
 * the result to this decorator so its reference preserves the outermost view.
 * This also applies to items created by the decorator, e.g. virtual directories.
 *
 * To change which items are visible, override doGet() and doListContents().
 * Return null for a missing item and yield only visible entries when listing.
 * Forward the access flags and respect the requested depth. Apply the same
 * restrictions to other operations such as readStream() and has() separately.
 *
 * To change metadata, override the direct getter and decorateItem(). The latter
 * runs for each item returned by get() or consumed from a listing, including
 * directories. The inner filesystem may already have the value or load it on
 * demand. A replacement can skip that lookup entirely.
 *
 * For example, a view that serves all files as PDFs could use these methods.
 *
 *     public function getMimeType(Uuid|string $location, int $accessFlags = self::NONE): string
 *     {
 *         return 'application/pdf';
 *     }
 *
 *     protected function decorateItem(FilesystemItem $item): FilesystemItem
 *     {
 *         return $item->isFile() ? $item->withMimeType('application/pdf') : $item;
 *     }
 *
 * If computing the replacement is expensive, pass a closure to the modifier. To
 * transform an existing value, capture the original item in that closure. Reading
 * the same property on the updated item would recurse.
 *
 *     return $item->withMimeType(static fn () => self::normalizeMimeType($item->getMimeType()));
 *
 * @see DirectoryFilterVirtualFilesystem
 *
 * @template T of VirtualFilesystemInterface
 *
 * @experimental
 */
trait VirtualFilesystemDecoratorTrait
{
    /**
     * @phpstan-var T
     */
    private readonly VirtualFilesystemInterface $inner;

    public function has(Uuid|string $location, int $accessFlags = VirtualFilesystemInterface::NONE): bool
    {
        return $this->inner->has($location, $accessFlags);
    }

    public function fileExists(Uuid|string $location, int $accessFlags = VirtualFilesystemInterface::NONE): bool
    {
        return $this->inner->fileExists($location, $accessFlags);
    }

    public function directoryExists(Uuid|string $location, int $accessFlags = VirtualFilesystemInterface::NONE): bool
    {
        return $this->inner->directoryExists($location, $accessFlags);
    }

    public function read(Uuid|string $location): string
    {
        return $this->inner->read($location);
    }

    public function readStream(Uuid|string $location)
    {
        return $this->inner->readStream($location);
    }

    public function write(Uuid|string $location, string $contents, array $options = []): void
    {
        $this->inner->write($location, $contents, $options);
    }

    public function writeStream(Uuid|string $location, $contents, array $options = []): void
    {
        $this->inner->writeStream($location, $contents, $options);
    }

    public function delete(Uuid|string $location): void
    {
        $this->inner->delete($location);
    }

    public function deleteDirectory(Uuid|string $location): void
    {
        $this->inner->deleteDirectory($location);
    }

    public function createDirectory(Uuid|string $location, array $options = []): void
    {
        $this->inner->createDirectory($location, $options);
    }

    public function copy(Uuid|string $source, string $destination, array $options = []): void
    {
        $this->inner->copy($source, $destination, $options);
    }

    public function move(Uuid|string $source, string $destination, array $options = []): void
    {
        $this->inner->move($source, $destination, $options);
    }

    public function get(Uuid|string $location, int $accessFlags = VirtualFilesystemInterface::NONE): FilesystemItem|null
    {
        $item = $this->doGet($location, $accessFlags);

        return null === $item ? null : $this->decorateItem($item)->withFilesystemView($this);
    }

    public function listContents(Uuid|string $location, bool $deep = false, int $accessFlags = VirtualFilesystemInterface::NONE): FilesystemItemIterator
    {
        $items = $this->doListContents($location, $deep, $accessFlags);

        return new FilesystemItemIterator($this->decorateItems($items));
    }

    protected function doGet(Uuid|string $location, int $accessFlags): FilesystemItem|null
    {
        return $this->inner->get($location, $accessFlags);
    }

    /**
     * @return iterable<FilesystemItem>
     */
    protected function doListContents(Uuid|string $location, bool $deep, int $accessFlags): iterable
    {
        return $this->inner->listContents($location, $deep, $accessFlags);
    }

    protected function decorateItem(FilesystemItem $item): FilesystemItem
    {
        return $item;
    }

    /**
     * @param iterable<FilesystemItem> $items
     *
     * @return \Generator<FilesystemItem>
     */
    private function decorateItems(iterable $items): \Generator
    {
        foreach ($items as $item) {
            yield $this->decorateItem($item)->withFilesystemView($this);
        }
    }

    public function getLastModified(Uuid|string $location, int $accessFlags = VirtualFilesystemInterface::NONE): int
    {
        return $this->inner->getLastModified($location, $accessFlags);
    }

    public function getFileSize(Uuid|string $location, int $accessFlags = VirtualFilesystemInterface::NONE): int
    {
        return $this->inner->getFileSize($location, $accessFlags);
    }

    public function getMimeType(Uuid|string $location, int $accessFlags = VirtualFilesystemInterface::NONE): string
    {
        return $this->inner->getMimeType($location, $accessFlags);
    }

    public function getExtraMetadata(Uuid|string $location, int $accessFlags = VirtualFilesystemInterface::NONE): ExtraMetadata
    {
        return $this->inner->getExtraMetadata($location, $accessFlags);
    }

    public function setExtraMetadata(Uuid|string $location, ExtraMetadata $metadata): void
    {
        $this->inner->setExtraMetadata($location, $metadata);
    }

    public function resolveUuid(Uuid $uuid): string
    {
        return $this->inner->resolveUuid($uuid);
    }

    public function generatePublicUri(Uuid|string $location, Options|null $options = null): UriInterface|null
    {
        return $this->inner->generatePublicUri($location, $options);
    }
}
