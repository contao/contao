<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Job;

use Contao\CoreBundle\Filesystem\FilesystemItem;
use Contao\CoreBundle\Job\Attachment;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\TranslatableMessage;

class AttachmentTest extends TestCase
{
    public function testGettersReturnProvidedData(): void
    {
        $filesystemItem = new FilesystemItem(true, 'debug.csv');

        $label = new TranslatableMessage('file_label.debug.csv', [], 'contao_jobs');
        $downloadUrl = 'https://foobar.com/uuid/file';

        $attachment = new Attachment($filesystemItem, $label, $downloadUrl);

        $this->assertSame($filesystemItem, $attachment->getFilesystemItem());
        $this->assertSame('debug.csv', $attachment->getFileName());
        $this->assertSame($label, $attachment->getFileLabel());
        $this->assertSame($downloadUrl, $attachment->getDownloadUrl());
    }
}
