<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Filesystem\Dbafs;

use Contao\CoreBundle\Filesystem\Dbafs\ChangeSet\ChangeSet;
use Contao\CoreBundle\Filesystem\FilesystemItem;
use Contao\CoreBundle\Filesystem\FilesystemItemIterator;
use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;

/**
 * @experimental
 */
class DbafsChangeEvent
{
    /**
     * @internal
     */
    public function __construct(
        private readonly ChangeSet $changeSet,
        private readonly string $filesystemName,
    ) {
    }

    public function getFilesystemName(): string
    {
        return $this->filesystemName;
    }

    /**
     * Contains paths relative to the named virtual filesystem.
     */
    public function getChangeSet(): ChangeSet
    {
        return $this->changeSet;
    }

    public function getCreatedFilesystemItems(VirtualFilesystemInterface $storage): FilesystemItemIterator
    {
        return new FilesystemItemIterator($this->listCreatedFilesystemItems($storage));
    }

    public function getUpdatedFilesystemItems(VirtualFilesystemInterface $storage, bool $includeLastModified = false): FilesystemItemIterator
    {
        return new FilesystemItemIterator($this->listUpdatedFilesystemItems($storage, $includeLastModified));
    }

    public function getDeletedFilesystemItems(): FilesystemItemIterator
    {
        return new FilesystemItemIterator($this->listDeletedFilesystemItems());
    }

    /**
     * @return \Generator<FilesystemItem>
     */
    private function listCreatedFilesystemItems(VirtualFilesystemInterface $storage): \Generator
    {
        foreach ($this->changeSet->getItemsToCreate() as $item) {
            if ($filesystemItem = $storage->get($item->getPath())) {
                yield $filesystemItem;
            }
        }
    }

    /**
     * @return \Generator<FilesystemItem>
     */
    private function listUpdatedFilesystemItems(VirtualFilesystemInterface $storage, bool $includeLastModified): \Generator
    {
        foreach ($this->changeSet->getItemsToUpdate($includeLastModified) as $item) {
            $oldPath = $item->getExistingPath();
            $path = $item->updatesPath() ? $item->getNewPath() : $oldPath;

            if (!$filesystemItem = $storage->get($path)) {
                continue;
            }

            yield $filesystemItem;

            if ($item->updatesPath()) {
                yield new FilesystemItem($filesystemItem->isFile(), $oldPath);
            }
        }
    }

    /**
     * @return \Generator<FilesystemItem>
     */
    private function listDeletedFilesystemItems(): \Generator
    {
        foreach ($this->changeSet->getItemsToDelete() as $item) {
            yield new FilesystemItem($item->isFile(), $item->getPath());
        }
    }
}
