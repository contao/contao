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
use Contao\CoreBundle\Search\Backend\BackendSearch;
use Contao\CoreBundle\Search\Backend\GroupedDocumentIds;
use Contao\CoreBundle\Search\Backend\Provider\FilesStorageProvider;
use Contao\CoreBundle\Search\Backend\ReindexConfig;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener('contao.dbafs.changed.files')]
class TriggerReindexOnFilesStorageUpdateListener
{
    public function __construct(private readonly BackendSearch $backendSearch)
    {
    }

    public function __invoke(DbafsChangeEvent $event): void
    {
        $documentIds = new GroupedDocumentIds();

        foreach ($event->getAffectedPaths() as $path) {
            $documentIds->addIdToType(FilesStorageProvider::TYPE, $path);
        }

        if ($documentIds->isEmpty()) {
            return;
        }

        $this->backendSearch->reindex(new ReindexConfig()->limitToDocumentIds($documentIds));
    }
}
