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

use Contao\CoreBundle\Filesystem\Dbafs\DbafsManager;
use Contao\CoreBundle\Filesystem\FileDownloadHelper;
use Contao\CoreBundle\Filesystem\MountManager;
use Contao\CoreBundle\Filesystem\VirtualFilesystem;
use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;
use Contao\CoreBundle\Job\Attachment;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\TranslatableMessage;

class AttachmentTest extends TestCase
{
    private VirtualFilesystemInterface $vfs;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vfs = new VirtualFilesystem(
            new MountManager($this->createStub(FileDownloadHelper::class))->mount(new InMemoryFilesystemAdapter()),
            $this->createStub(DbafsManager::class),
        );
    }

    public function testGettersReturnProvidedData(): void
    {
        $this->vfs->write('debug.csv', 'foobar');
        $filesystemItem = $this->vfs->get('debug.csv');

        $label = new TranslatableMessage('file_label.debug.csv', [], 'contao_jobs');
        $downloadUrl = 'https://foobar.com/uuid/file';

        $attachment = new Attachment($filesystemItem, $label, $downloadUrl, $this->vfs);

        $this->assertSame($filesystemItem, $attachment->getFilesystemItem());
        $this->assertSame('debug.csv', $attachment->getFileName());
        $this->assertSame($label, $attachment->getFileLabel());
        $this->assertSame($downloadUrl, $attachment->getDownloadUrl());
    }

    public function testToStreamedResponseStreamsContentAndSetsHeaders(): void
    {
        $this->vfs->write('debug.csv', 'foobar');
        $filesystemItem = $this->vfs->get('debug.csv');

        $storage = $this->createMock(VirtualFilesystemInterface::class);
        $storage
            ->expects($this->once())
            ->method('readStream')
            ->with('debug.csv')
            ->willReturnCallback($this->vfs->readStream(...))
        ;

        $attachment = new Attachment(
            $filesystemItem,
            new TranslatableMessage('file_label.debug.csv', [], 'contao_jobs'),
            'https://foobar.com/uuid/file',
            $storage,
        );

        $response = $attachment->toStreamedResponse();

        $this->assertSame('text/csv', $response->headers->get('Content-Type'));

        $disposition = $response->headers->get('Content-Disposition');
        $this->assertNotNull($disposition);
        $this->assertStringContainsString('attachment', $disposition);
        $this->assertStringContainsString('debug.csv', $disposition);

        $this->expectOutputString('foobar');

        $response->sendContent();
    }

    #[DataProvider('provideLegacyStorageArguments')]
    public function testFallsBackToTheItemStorage(array $storageArguments): void
    {
        $this->vfs->write('debug.csv', 'foobar');

        $this->expectUserDeprecationMessage('Since contao/core-bundle 6.1: Not passing a virtual filesystem to "Contao\CoreBundle\Job\Attachment::__construct()" is deprecated and will no longer work in Contao 7.');

        $attachment = new Attachment(
            $this->vfs->get('debug.csv'),
            new TranslatableMessage('file_label.debug.csv', [], 'contao_jobs'),
            'https://foobar.com/uuid/file',
            ...$storageArguments,
        );

        $this->expectOutputString('foobar');

        $attachment->toStreamedResponse()->sendContent();
    }

    public static function provideLegacyStorageArguments(): iterable
    {
        yield 'omitted storage' => [[]];
        yield 'explicit null' => [[null]];
    }
}
