<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Functional;

use Contao\BackendUser;
use Contao\CoreBundle\Exception\AccessDeniedException;
use Contao\CoreBundle\File\TextTrack;
use Contao\CoreBundle\File\TextTrackType;
use Contao\CoreBundle\Filesystem\CompositeMetadataValidator;
use Contao\CoreBundle\Filesystem\Dbafs\ChangeSet\ChangeSet;
use Contao\CoreBundle\Filesystem\Dbafs\Dbafs;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsManager;
use Contao\CoreBundle\Filesystem\Dbafs\Hashing\HashGenerator;
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Filesystem\FileDownloadHelper;
use Contao\CoreBundle\Filesystem\FilesystemPermissionChecker;
use Contao\CoreBundle\Filesystem\MountManager;
use Contao\CoreBundle\Filesystem\VirtualFilesystem;
use Contao\CoreBundle\Filesystem\VirtualFilesystemRegistry;
use Contao\Image\ImportantPart;
use Contao\System;
use Contao\TestCase\FunctionalTestCase;
use League\Flysystem\Config;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

class DbafsTest extends FunctionalTestCase
{
    private VirtualFilesystem $filesystem;

    private Dbafs $dbafs;

    private MountManager $mountManager;

    private DbafsManager $dbafsManager;

    private FilesystemAdapter $adapter;

    protected function setUp(): void
    {
        parent::setUp();

        $registry = $this->createStub(VirtualFilesystemRegistry::class);
        $registry
            ->method('getIdentity')
            ->willReturn('files')
        ;

        $this->filesystem = new VirtualFilesystem(
            $this->mountManager = new MountManager($this->createStub(FileDownloadHelper::class))->mount($this->adapter = new InMemoryFilesystemAdapter()),
            $this->dbafsManager = new DbafsManager($this->createStub(EventDispatcherInterface::class), $registry, new CompositeMetadataValidator()),
        );

        $container = $this->createClient()->getContainer();
        System::setContainer($container);

        $this->dbafs = new Dbafs(
            new HashGenerator('md5', true),
            $container->get('database_connection'),
            $container->get('event_dispatcher'),
            $this->filesystem,
            'tl_files',
        );

        $this->dbafs->addMetadataMapper($container->get('contao.filesystem.dbafs.metadata.important_part_mapper'));
        $this->dbafs->addMetadataMapper($container->get('contao.filesystem.dbafs.localized_metadata_mapper'));
        $this->dbafs->addMetadataMapper($container->get('contao.filesystem.dbafs.metadata.text_track_mapper'));

        $this->dbafsManager->register($this->dbafs, '', $this->filesystem);
        $this->dbafs->useLastModified();

        static::resetDatabaseSchema();
    }

    public function testChecksMetadataPermissionsBeforeDeletingTranslations(): void
    {
        $this->filesystem->write('photo.jpg', 'image');
        $this->filesystem->setExtraMetadata('photo.jpg', new ExtraMetadata()->withLocalized('title', 'en', 'Zebra'));

        $container = self::getContainer();

        $user = new \ReflectionClass(BackendUser::class)->newInstanceWithoutConstructor();
        $user->username = 'editor';
        $user->admin = false;
        $user->filemounts = [$container->getParameter('contao.upload_path')];
        $user->modules = ['files'];
        $user->fop = 'f2';
        $user->alexf = [];

        $checked = new VirtualFilesystem(
            $this->mountManager,
            $this->dbafsManager,
            permissionChecker: new FilesystemPermissionChecker($container->get('security.helper'), 'files', $user),
        );

        try {
            $checked->setExtraMetadata('photo.jpg', new ExtraMetadata());

            $this->fail('Deleting the title requires permission to edit tl_files.meta.');
        } catch (AccessDeniedException $exception) {
            $this->assertStringContainsString('edit file metadata', $exception->getMessage());
        }

        $this->dbafs->reset();
        $this->assertSame('Zebra', $checked->getExtraMetadata('photo.jpg')->forLocale('en')->getTitle());

        $user->alexf = ['tl_files::meta'];
        $checked->setExtraMetadata('photo.jpg', new ExtraMetadata());

        $this->dbafs->reset();
        $this->assertSame([], $checked->getExtraMetadata('photo.jpg')->getTranslations());
    }

    public function testRemovesLastTranslationAfterReload(): void
    {
        $this->filesystem->write('photo.jpg', 'image');
        $this->filesystem->setExtraMetadata('photo.jpg', new ExtraMetadata()->withLocalized('title', 'de', 'München'));

        $this->dbafs->reset();

        $metadata = $this->filesystem->getExtraMetadata('photo.jpg');
        $this->assertSame('München', $metadata->forLocale('de')->getTitle());

        $this->filesystem->setExtraMetadata('photo.jpg', $metadata->withoutLocalized('title', 'de'));
        $this->dbafs->reset();

        $this->assertSame([], $this->filesystem->getExtraMetadata('photo.jpg')->getTranslations());
    }

    public function testSupportsMetaFieldsConfiguredAsAList(): void
    {
        $this->dbafs->getMetadataFields();
        $original = $GLOBALS['TL_DCA']['tl_files']['fields']['meta']['eval']['metaFields'];

        try {
            $GLOBALS['TL_DCA']['tl_files']['fields']['meta']['eval']['metaFields'] = ['title', 'credit'];
            $this->dbafs->reset();
            $this->assertArrayHasKey('credit', $this->dbafs->getMetadataFields());
        } finally {
            $GLOBALS['TL_DCA']['tl_files']['fields']['meta']['eval']['metaFields'] = $original;
        }
    }

    public function testRejectsTranslationsForNonLocalizedFields(): void
    {
        $this->filesystem->write('photo.jpg', 'image');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The metadata field "importantPart" is not localized.');

        $this->filesystem->setExtraMetadata('photo.jpg', new ExtraMetadata()->withLocalized('importantPart', 'en', new ImportantPart()));
    }

    public function testRejectsPlainValuesForLocalizedFieldsBeforeWriting(): void
    {
        $this->filesystem->write('photo.jpg', 'image');
        $this->filesystem->setExtraMetadata('photo.jpg', new ExtraMetadata()->withLocalized('title', 'de', 'München'));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The metadata field "title" requires a LocalizedValue.');

        $this->filesystem->setExtraMetadata('photo.jpg', new ExtraMetadata(['title' => 'Munich']));
    }

    public function testReplacementRemovesOmittedFields(): void
    {
        $this->filesystem->write('photo.jpg', 'image');

        $metadata = new ExtraMetadata(['textTrack' => new TextTrack('de', TextTrackType::captions)])
            ->withLocalized('title', 'de', 'München')
        ;

        $this->filesystem->setExtraMetadata('photo.jpg', $metadata);
        $this->filesystem->setExtraMetadata('photo.jpg', new ExtraMetadata(['importantPart' => new ImportantPart()]));

        $this->dbafs->reset();
        $metadata = $this->filesystem->getExtraMetadata('photo.jpg');
        $this->assertSame(['importantPart'], array_keys($metadata->all()));

        $this->filesystem->setExtraMetadata('photo.jpg', new ExtraMetadata());

        $this->dbafs->reset();
        $this->assertSame([], $this->filesystem->getExtraMetadata('photo.jpg')->all());
    }

    public function testUpdatingRetrievedMetadataPreservesOtherFields(): void
    {
        $this->filesystem->write('photo.jpg', 'image');
        $this->filesystem->setExtraMetadata('photo.jpg', new ExtraMetadata()->withLocalized('title', 'de', 'München'));

        $metadata = $this->filesystem->getExtraMetadata('photo.jpg');
        $updated = $metadata->with('importantPart', new ImportantPart());

        $this->filesystem->setExtraMetadata('photo.jpg', $updated);

        $this->dbafs->reset();
        $metadata = $this->filesystem->getExtraMetadata('photo.jpg');
        $this->assertSame('München', $metadata->forLocale('de')->getTitle());
        $this->assertNotNull($metadata->getImportantPart());
    }

    public function testChangingOneTranslationPreservesOtherFieldsInTheSameColumn(): void
    {
        $this->filesystem->write('photo.jpg', 'image');

        $metadata = new ExtraMetadata()
            ->withLocalized('title', 'de', 'München')
            ->withLocalized('title', 'en', 'Munich')
            ->withLocalized('alt', 'de', 'Skyline')
        ;

        $this->filesystem->setExtraMetadata('photo.jpg', $metadata);
        $this->filesystem->setExtraMetadata('photo.jpg', $metadata->withLocalized('title', 'de', 'München bei Nacht'));

        $this->dbafs->reset();

        $this->assertSame(
            ['de' => ['title' => 'München bei Nacht', 'alt' => 'Skyline'], 'en' => ['title' => 'Munich']],
            $this->filesystem->getExtraMetadata('photo.jpg')->getTranslations(),
        );
    }

    public function testAlterFilesystemAndSync(): void
    {
        // Expect no changes initially
        $this->assertTrue($this->dbafs->sync()->isEmpty());

        // Write to the virtual filesystem; expect automatic syncing, thus no changes
        // when syncing
        $this->filesystem->write('file1', '1');
        $this->filesystem->createDirectory('123');
        $this->filesystem->write('123/file2', '2');

        $this->assertTrue($this->dbafs->sync()->isEmpty());

        // Directly write to the adapter; expect changes when syncing
        $this->adapter->move('file1', '123/file1', new Config());
        $this->adapter->write('file3', '3', new Config());

        $this->assertFile1MovedAndFile3Created($this->dbafs->sync());

        // Partial sync of 123 directory, then full sync
        $this->adapter->delete('123/file1');
        $this->adapter->delete('file3');

        $this->assertFile1Deleted($this->dbafs->sync('123/**'));
        $this->assertFile3Deleted($this->dbafs->sync());
    }

    public function testAutomaticallySyncsFiles(): void
    {
        // Adding a file should automatically update the Dbafs; we're using paths with
        // numeric strings here to also test their correct handling inside the Dbafs
        // class (see #5618).
        $this->filesystem->write('1', '');

        $contents = $this->filesystem->listContents('')->toArray();
        $this->assertCount(1, $contents);
        $this->assertSame('1', $contents[0]->getPath());

        // Moving a file should automatically update the Dbafs
        $this->filesystem->move('1', '2');

        $contents = $this->filesystem->listContents('')->toArray();
        $this->assertCount(1, $contents);
        $this->assertSame('2', $contents[0]->getPath());

        // Deleting a file should automatically update the Dbafs
        $this->filesystem->delete('2');

        $contents = $this->filesystem->listContents('')->toArray();
        $this->assertCount(0, $contents);
    }

    public function testCreateAndAccessFile(): void
    {
        // Ensure that "foo" is marked as non-existent resource in the DBFAS cache
        $this->assertFalse($this->filesystem->fileExists('foo'));

        // Creating a file should update the cache
        $this->filesystem->write('foo', 'bar');

        $this->assertTrue($this->filesystem->fileExists('foo'));
        $this->assertTrue($this->filesystem->has('foo'));

        $contents = $this->filesystem->listContents('')->toArray();

        $this->assertCount(1, $contents);
        $this->assertSame('foo', $contents[0]->getPath());
    }

    public function testSingleFileSyncPreservesParentHashesAndRecordIdentity(): void
    {
        $this->dbafs->setDatabasePathPrefix('files');
        $this->dbafs->useLastModified(false);

        $file = 'parent_%!/nested/image.jpg';

        foreach ([$file, 'parent_%!/nested/sibling', 'parent_%!/other/child', 'unrelated/file'] as $path) {
            $this->filesystem->write($path, $path);
        }

        $db = self::getContainer()->get('database_connection');
        $uuid = $db->fetchOne('SELECT uuid FROM tl_files WHERE path = ?', ['files/'.$file]);

        $this->assertIsString($uuid);

        $db->update('tl_files', ['meta' => 'preserve-me'], ['uuid' => $uuid]);

        $this->filesystem->write($file, 'updated');
        $this->assertTrue($this->dbafs->computeChangeSet()->isEmpty());

        $this->filesystem->move($file, 'unrelated/moved.jpg');
        $this->assertSame(['path' => 'files/unrelated/moved.jpg', 'meta' => 'preserve-me'], $db->fetchAssociative('SELECT path, meta FROM tl_files WHERE uuid = ?', [$uuid]));
        $this->assertTrue($this->dbafs->computeChangeSet()->isEmpty());

        $this->filesystem->delete('unrelated/moved.jpg');
        $this->assertFalse($db->fetchOne('SELECT path FROM tl_files WHERE uuid = ?', [$uuid]));
        $this->assertTrue($this->dbafs->computeChangeSet()->isEmpty());
    }

    public function testScopedSyncDetectsMovesAndRemovesFormerDescendants(): void
    {
        $this->dbafs->useLastModified(false);

        $this->filesystem->write('parent/branch/old', 'content');
        $this->filesystem->write('parent/sibling', 'content');

        $uuid = $this->dbafs->getRecord('parent/branch/old')?->getUuid();
        $this->assertNotNull($uuid);

        $this->adapter->move('parent/branch/old', 'parent/branch/new', new Config());
        $this->dbafs->sync('parent/branch');
        $this->assertSame('parent/branch/new', $this->dbafs->getPathFromUuid($uuid));
        $this->assertTrue($this->dbafs->computeChangeSet()->isEmpty());

        $this->adapter->deleteDirectory('parent/branch');
        $this->adapter->write('parent/branch', 'replacement', new Config());

        $this->dbafs->sync('parent/branch');
        $this->assertNull($this->dbafs->getPathFromUuid($uuid));
        $this->assertTrue($this->dbafs->computeChangeSet()->isEmpty());
    }

    private function assertFile1MovedAndFile3Created(ChangeSet $changeSet): void
    {
        // Items to create
        $itemsToCreate = $changeSet->getItemsToCreate();
        $this->assertCount(1, $itemsToCreate);

        $this->assertSame('file3', $itemsToCreate[0]->getPath());
        $this->assertSame(md5('3'), $itemsToCreate[0]->getHash());
        $this->assertTrue($itemsToCreate[0]->isFile());

        // Items to update
        $itemsToUpdate = $changeSet->getItemsToUpdate();
        $this->assertCount(2, $itemsToUpdate);

        $this->assertSame('123', $itemsToUpdate[0]->getExistingPath());
        $this->assertFalse($itemsToUpdate[0]->updatesPath());
        $this->assertTrue($itemsToUpdate[0]->updatesHash());
        $this->assertSame('56840dad0dd1d66fe8f3c3a0f41879b1', $itemsToUpdate[0]->getNewHash());

        $this->assertSame('file1', $itemsToUpdate[1]->getExistingPath());
        $this->assertTrue($itemsToUpdate[1]->updatesPath());
        $this->assertFalse($itemsToUpdate[1]->updatesHash());
        $this->assertSame('123/file1', $itemsToUpdate[1]->getNewPath());

        // Items to delete
        $this->assertEmpty($changeSet->getItemsToDelete());
    }

    private function assertFile1Deleted(ChangeSet $changeSet): void
    {
        // Items to create
        $this->assertEmpty($changeSet->getItemsToCreate());

        // Items to update
        $itemsToUpdate = $changeSet->getItemsToUpdate();
        $this->assertCount(1, $itemsToUpdate);

        $this->assertSame('123', $itemsToUpdate[0]->getExistingPath());
        $this->assertFalse($itemsToUpdate[0]->updatesPath());
        $this->assertTrue($itemsToUpdate[0]->updatesHash());
        $this->assertSame('4fdc634444e398f6d8aed051313817e6', $itemsToUpdate[0]->getNewHash());

        // Items to delete
        $itemsToDelete = $changeSet->getItemsToDelete();
        $this->assertCount(1, $itemsToDelete);

        $this->assertSame('123/file1', $itemsToDelete[0]->getPath());
        $this->assertTrue($itemsToDelete[0]->isFile());
    }

    private function assertFile3Deleted(ChangeSet $changeSet): void
    {
        // Items to create
        $this->assertEmpty($changeSet->getItemsToCreate());

        // Items to update
        $this->assertEmpty($changeSet->getItemsToUpdate());

        // Items to delete
        $itemsToDelete = $changeSet->getItemsToDelete();
        $this->assertCount(1, $itemsToDelete);

        $this->assertSame('file3', $itemsToDelete[0]->getPath());
        $this->assertTrue($itemsToDelete[0]->isFile());
    }
}
