<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Filesystem\Dbafs;

use Contao\CoreBundle\File\TextTrack;
use Contao\CoreBundle\Filesystem\Dbafs\Dbafs;
use Contao\CoreBundle\Filesystem\Dbafs\Hashing\HashGeneratorInterface;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\Localized;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\LocalizedMetadataMapper;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataField;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataMapperInterface;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\TextTrackMapper;
use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;
use Contao\CoreBundle\Tests\TestCase;
use Contao\FilesModel;
use Doctrine\DBAL\Connection;
use Symfony\Component\EventDispatcher\EventDispatcher;

class MetadataMapperTest extends TestCase
{
    public function testDeclaresLocalizedObjectType(): void
    {
        $field = new MetadataField('track', Localized::of(TextTrack::class));

        $this->assertInstanceOf(Localized::class, $field->type);
        $this->assertSame(TextTrack::class, $field->type->valueType);
    }

    public function testResolvesFieldsLazilyUntilReset(): void
    {
        $dbafs = new Dbafs($this->createStub(HashGeneratorInterface::class), $this->createStub(Connection::class), new EventDispatcher(), $this->createStub(VirtualFilesystemInterface::class), 'tl_files');

        $files = $this->createAdapterMock(['getMetaFields']);
        $files
            ->expects($this->exactly(2))
            ->method('getMetaFields')
            ->willReturn(['title'], ['caption'])
        ;

        $mapper = new LocalizedMetadataMapper($this->createContaoFrameworkStub([FilesModel::class => $files]));
        $dbafs->addMetadataMapper($mapper);
        $mapper->addField(new MetadataField('credit', Localized::of('string')));

        $this->assertSame(['credit', 'title'], array_keys($dbafs->getMetadataFields()));
        $this->assertSame(['credit', 'title'], array_keys($dbafs->getMetadataFields()));

        $dbafs->reset();
        $this->assertSame(['credit', 'caption'], array_keys($dbafs->getMetadataFields()));
    }

    public function testRejectsMapperRegistrationAfterFieldResolutionUntilReset(): void
    {
        $dbafs = new Dbafs($this->createStub(HashGeneratorInterface::class), $this->createStub(Connection::class), new EventDispatcher(), $this->createStub(VirtualFilesystemInterface::class), 'tl_files');
        $this->assertSame([], $dbafs->getMetadataFields());

        try {
            $dbafs->addMetadataMapper(new TextTrackMapper());

            $this->fail('Expected late mapper registration to be rejected.');
        } catch (\LogicException $e) {
            $this->assertSame('Cannot register a metadata mapper after the metadata fields have been resolved.', $e->getMessage());
        }

        $dbafs->reset();
        $dbafs->addMetadataMapper(new TextTrackMapper());

        $this->assertArrayHasKey('textTrack', $dbafs->getMetadataFields());
    }

    public function testRejectsDuplicateFieldsAndColumns(): void
    {
        $dbafs = new Dbafs($this->createStub(HashGeneratorInterface::class), $this->createStub(Connection::class), new EventDispatcher(), $this->createStub(VirtualFilesystemInterface::class), 'tl_photos');

        $photoMapper = $this->createStub(MetadataMapperInterface::class);
        $photoMapper
            ->method('getFields')
            ->willReturn([new MetadataField('location')])
        ;
        $photoMapper
            ->method('getColumns')
            ->willReturn(['location_lat', 'location_long'])
        ;

        $dbafs->addMetadataMapper($photoMapper);

        $mapper = $this->createStub(MetadataMapperInterface::class);
        $mapper
            ->method('getFields')
            ->willReturn([new MetadataField('other')])
        ;
        $mapper
            ->method('getColumns')
            ->willReturn(['location_lat'])
        ;

        try {
            $dbafs->addMetadataMapper($mapper);

            $this->fail('Expected duplicate column to be rejected.');
        } catch (\LogicException $e) {
            $this->assertSame('The metadata column "location_lat" is already mapped.', $e->getMessage());
        }

        $duplicate = $this->createStub(MetadataMapperInterface::class);
        $duplicate
            ->method('getFields')
            ->willReturn([new MetadataField('location')])
        ;
        $duplicate
            ->method('getColumns')
            ->willReturn(['coordinates'])
        ;

        $dbafs->addMetadataMapper($duplicate);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The metadata field "location" is already mapped.');

        $dbafs->getMetadataFields();
    }
}
