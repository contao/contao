<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Filesystem\Dbafs\Metadata;

use Contao\CoreBundle\File\TextTrack;
use Contao\CoreBundle\File\TextTrackType;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\ImportantPartMapper;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\Localized;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\LocalizedMetadataMapper;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataField;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\TextTrackMapper;
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Tests\TestCase;
use Contao\FilesModel;
use Contao\Image\ImportantPart;

class CoreMetadataMapperTest extends TestCase
{
    public function testImportantPart(): void
    {
        $mapper = new ImportantPartMapper();

        $row = [
            'importantPartX' => 0.1,
            'importantPartY' => 0.2,
            'importantPartWidth' => 0.3,
            'importantPartHeight' => 0.4,
        ];

        $metadata = $mapper->fromDatabase(array_map(strval(...), $row));
        $this->assertInstanceOf(ImportantPart::class, $metadata->getImportantPart());
        $this->assertSame($row, $mapper->toDatabase($metadata));
        $this->assertFalse($mapper->fromDatabase(['importantPartX' => 0.1])->has('importantPart'));
        $this->assertSame([], $mapper->fromDatabase($mapper->toDatabase(new ExtraMetadata()))->all());
    }

    public function testTextTrack(): void
    {
        $mapper = new TextTrackMapper();

        foreach ([TextTrackType::captions, null] as $type) {
            $row = ['textTrackLanguage' => 'de', 'textTrackType' => $type?->value];
            $metadata = $mapper->fromDatabase($row);
            $this->assertInstanceOf(TextTrack::class, $metadata->getTextTrack());
            $this->assertSame($type, $metadata->getTextTrack()->getType());
            $this->assertSame($row, $mapper->toDatabase($metadata));
        }

        $this->assertFalse($mapper->fromDatabase(['textTrackLanguage' => ''])->has('textTrack'));
    }

    public function testCombinesExplicitAndDcaFields(): void
    {
        $files = $this->createConfiguredAdapterStub(['getMetaFields' => ['title', 'custom', 'rating']]);

        $mapper = new LocalizedMetadataMapper($this->createContaoFrameworkStub([FilesModel::class => $files]));
        $mapper->addField($rating = new MetadataField('rating', Localized::of('int')));

        $fields = iterator_to_array($mapper->getFields(), false);
        $this->assertCount(3, $fields);
        $this->assertSame($rating, $fields[0]);
        $this->assertSame('title', $fields[1]->name);
        $this->assertSame('custom', $fields[2]->name);
        $this->assertInstanceOf(Localized::class, $fields[2]->type);
        $this->assertSame('string', $fields[2]->type->valueType);
    }

    public function testRejectsObjectsThatCannotBeReadBackFromTheMetaColumn(): void
    {
        $mapper = new LocalizedMetadataMapper($this->createContaoFrameworkStub());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot store stdClass in tl_files.meta.');

        $mapper->toDatabase(new ExtraMetadata()->withLocalized('credit', 'en', new \stdClass()));
    }

    public function testRoundTripsCustomTranslationsWithoutPersistingFallbacks(): void
    {
        $mapper = new LocalizedMetadataMapper($this->createContaoFrameworkStub());
        $row = ['meta' => serialize(['de' => ['title' => 'München'], 'en' => ['title' => 'Munich', 'custom' => 'Skyline']])];

        $metadata = $mapper->fromDatabase($row);
        $this->assertSame('Skyline', $metadata->forLocale('de', 'en')->get('custom'));
        $this->assertSame($row, $mapper->toDatabase($metadata));
        $this->assertSame(['meta' => serialize([])], $mapper->toDatabase(new ExtraMetadata()));
    }
}
