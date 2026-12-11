<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Search\Backend\EventListener;

use Contao\CoreBundle\Filesystem\Dbafs\DbafsChangeEvent;
use Contao\CoreBundle\Search\Backend\BackendSearch;
use Contao\CoreBundle\Search\Backend\EventListener\TriggerReindexOnFilesStorageUpdateListener;
use Contao\CoreBundle\Search\Backend\ReindexConfig;
use Contao\CoreBundle\Tests\TestCase;

class TriggerReindexOnFilesStorageUpdateListenerTest extends TestCase
{
    public function testInvokeTriggersReindexOnFilesStorageElements(): void
    {
        $backendSearch = $this->createMock(BackendSearch::class);
        $backendSearch
            ->expects($this->once())
            ->method('reindex')
            ->with($this->callback(
                static fn (ReindexConfig $config) => [
                    'contao.vfs.files' => ['foo', 'bar', 'bar2', 'meta', 'baz', 'dir'],
                ] === $config->getLimitedDocumentIds()->toArray(),
            ))
        ;

        $listener = new TriggerReindexOnFilesStorageUpdateListener($backendSearch);

        $listener(new DbafsChangeEvent(
            ['foo'],
            [['path' => 'bar', 'newPath' => 'bar2'], ['path' => 'meta']],
            ['baz', 'dir'],
        ));
    }
}
