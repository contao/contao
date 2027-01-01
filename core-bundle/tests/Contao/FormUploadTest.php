<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Contao;

use Contao\Config;
use Contao\CoreBundle\Tests\TestCase;
use Contao\Dbafs;
use Contao\DcaExtractor;
use Contao\DcaLoader;
use Contao\Files;
use Contao\FilesModel;
use Contao\FormUpload;
use Contao\Model\Registry;
use Contao\StringUtil;
use Contao\System;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Doctrine\DBAL\Schema\Schema;
use Psr\Log\LoggerInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Translation\Translator;

class FormUploadTest extends TestCase
{
    private string $uploadFolder = '';

    private string $uuid = '';

    protected function setUp(): void
    {
        parent::setUp();

        require_once __DIR__.'/../Fixtures/functions/upload.php';

        $tempDir = $this->getTempDir();
        $this->uploadFolder = $tempDir.'/outside';

        $filesystem = new Filesystem();
        $filesystem->mkdir([$this->uploadFolder, $tempDir.'/contao/languages/en', $tempDir.'/contao/dca']);
        $filesystem->dumpFile($this->uploadFolder.'/test.txt', 'original');

        $container = $this->getContainerWithContaoConfiguration($tempDir);
        $container->setParameter('contao.resources_paths', [$tempDir.'/contao']);

        $schemaManager = $this->createStub(AbstractSchemaManager::class);
        $schemaManager
            ->method('introspectSchema')
            ->willReturn(new Schema())
        ;

        $connection = $this->createStub(Connection::class);
        $connection
            ->method('createSchemaManager')
            ->willReturn($schemaManager)
        ;

        $container->set('translator', $this->createStub(Translator::class));
        $container->set('database_connection', $connection);
        $container->set('monolog.logger.contao.files', $this->createStub(LoggerInterface::class));
        System::setContainer($container);

        $this->uuid = StringUtil::uuidToBin('0ca0ba5c-d0ac-11ef-a8ae-2c9f7cd4c4b2');

        $GLOBALS['TL_LANG']['UNITS'] = ['B', 'KiB', 'MiB', 'GiB', 'TiB', 'PiB', 'EiB', 'ZiB', 'YiB'];
        $GLOBALS['TL_LANG']['MSC']['decimalSeparator'] = '.';
        $GLOBALS['TL_LANG']['MSC']['thousandsSeparator'] = ',';
        $GLOBALS['TL_DCA']['tl_files'] = [];
        $GLOBALS['TL_MODELS']['tl_files'] = FilesModel::class;

        $folder = new FilesModel();
        $folder->id = 1;
        $folder->uuid = $this->uuid;
        $folder->path = 'outside';
        $folder->type = 'folder';

        Registry::getInstance()->register($folder);
        Registry::getInstance()->registerAlias($folder, 'uuid', $this->uuid);
    }

    protected function tearDown(): void
    {
        $_FILES = [];
        unset($GLOBALS['TL_LANG'], $GLOBALS['TL_DCA'], $GLOBALS['TL_MIME'], $GLOBALS['TL_MODELS']);

        Registry::getInstance()->reset();
        $this->resetStaticProperties([System::class, Dbafs::class, Config::class, DcaExtractor::class, DcaLoader::class, Registry::class, Files::class]);

        parent::tearDown();
    }

    public function testDoesNotOverwriteExistingFilesBeforeTheFormIsValid(): void
    {
        $tmpFile = $this->getTempDir().'/php-upload';
        (new Filesystem())->dumpFile($tmpFile, 'new');

        $_FILES['upload'] = [
            'name' => 'test.txt',
            'type' => 'text/plain',
            'tmp_name' => $tmpFile,
            'error' => 0,
            'size' => 3,
        ];

        $widget = new FormUpload([
            'name' => 'upload',
            'extensions' => 'txt',
            'storeFile' => true,
            'uploadFolder' => StringUtil::binToUuid($this->uuid),
        ]);

        $widget->deferStorage = true;
        $widget->validate();

        $this->assertFalse($widget->hasErrors());
        $this->assertSame('original', file_get_contents($this->uploadFolder.'/test.txt'));

        // The file is only stored once the whole form has been validated
        $widget->storeFiles();

        $this->assertSame('new', file_get_contents($this->uploadFolder.'/test.txt'));
        $this->assertTrue($widget->value['uploaded']);
    }

    public function testStoresTheFileDuringValidationByDefault(): void
    {
        $tmpFile = $this->getTempDir().'/php-upload';
        (new Filesystem())->dumpFile($tmpFile, 'new');

        $_FILES['upload'] = [
            'name' => 'test.txt',
            'type' => 'text/plain',
            'tmp_name' => $tmpFile,
            'error' => 0,
            'size' => 3,
        ];

        $widget = new FormUpload([
            'name' => 'upload',
            'extensions' => 'txt',
            'storeFile' => true,
            'uploadFolder' => StringUtil::binToUuid($this->uuid),
        ]);

        $widget->validate();

        $this->assertFalse($widget->hasErrors());
        $this->assertSame('new', file_get_contents($this->uploadFolder.'/test.txt'));
        $this->assertTrue($widget->value['uploaded']);
    }

    public function testAddsASuffixWhenStoringWithDoNotOverwrite(): void
    {
        $tmpFile = $this->getTempDir().'/php-upload';
        (new Filesystem())->dumpFile($tmpFile, 'new');

        $_FILES['upload'] = [
            'name' => 'test.txt',
            'type' => 'text/plain',
            'tmp_name' => $tmpFile,
            'error' => 0,
            'size' => 3,
        ];

        $widget = new FormUpload([
            'name' => 'upload',
            'extensions' => 'txt',
            'storeFile' => true,
            'doNotOverwrite' => true,
            'uploadFolder' => StringUtil::binToUuid($this->uuid),
        ]);

        $widget->deferStorage = true;
        $widget->validate();
        $widget->storeFiles();

        $this->assertSame('original', file_get_contents($this->uploadFolder.'/test.txt'));
        $this->assertSame('new', file_get_contents($this->uploadFolder.'/test__2.txt'));
        $this->assertSame('test__2.txt', $widget->value['name']);
    }
}
