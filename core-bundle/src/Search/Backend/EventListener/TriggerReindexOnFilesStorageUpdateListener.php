<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Search\Backend\EventListener;

use Contao\CoreBundle\Filesystem\Dbafs\DbafsChangeEvent;
use Contao\CoreBundle\Filesystem\FilesystemItem;
use Contao\CoreBundle\Filesystem\VirtualFilesystemRegistry;
use Contao\CoreBundle\Search\Backend\BackendSearch;
use Contao\CoreBundle\Search\Backend\GroupedDocumentIds;
use Contao\CoreBundle\Search\Backend\Provider\FilesStorageProvider;
use Contao\CoreBundle\Search\Backend\ReindexConfig;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
class TriggerReindexOnFilesStorageUpdateListener
{
    public function __construct(
        private readonly BackendSearch $backendSearch,
        private readonly VirtualFilesystemRegistry $filesystems,
        private readonly string $filesystemName,
    ) {
    }

    public function __invoke(DbafsChangeEvent $event): void
    {
        if ($event->getFilesystemName() !== $this->filesystemName) {
            return;
        }

        $documentIds = new GroupedDocumentIds();

        foreach ($this->getChangedFiles($event) as $item) {
            $documentIds->addIdToType(FilesStorageProvider::TYPE, $item->getPath());
        }

        if ($documentIds->isEmpty()) {
            return;
        }

        $this->backendSearch->reindex(new ReindexConfig()->limitToDocumentIds($documentIds));
    }

    /**
     * @return \Generator<FilesystemItem>
     */
    private function getChangedFiles(DbafsChangeEvent $event): \Generator
    {
        $storage = $this->filesystems->get($this->filesystemName);

        yield from $event->getCreatedFilesystemItems($storage)->files();
        yield from $event->getUpdatedFilesystemItems($storage)->files();
        yield from $event->getDeletedFilesystemItems()->files();
    }
}
