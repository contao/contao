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
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataField;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataMapperInterface;
use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;
use Contao\CoreBundle\Tests\TestCase;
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

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The metadata field "location" is already mapped.');

        $dbafs->addMetadataMapper($photoMapper);
    }
}
