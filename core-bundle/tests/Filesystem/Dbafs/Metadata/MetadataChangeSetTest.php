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

use Contao\CoreBundle\File\LocalizedValue;
use Contao\CoreBundle\File\TextTrack;
use Contao\CoreBundle\File\TextTrackType;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\Localized;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataChange;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataChangeSet;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataChangeType;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataField;
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Tests\TestCase;
use Contao\Image\ImportantPart;

class MetadataChangeSetTest extends TestCase
{
    public function testComparesLogicalFields(): void
    {
        $before = new ImportantPart(0.1, 0.2, 0.3, 0.4);
        $after = new ImportantPart(0.2, 0.2, 0.3, 0.4);

        $changeSet = new MetadataChangeSet(
            new ExtraMetadata(['importantPart' => $before, 'credit' => 'Alice']),
            new ExtraMetadata(['importantPart' => $after, 'rating' => 5]),
        );

        $this->assertCount(3, $changeSet->changes);
        $this->assertChange($changeSet->changes[0], 'importantPart', MetadataChangeType::update, $before, $after);
        $this->assertChange($changeSet->changes[1], 'credit', MetadataChangeType::delete, 'Alice', null);
        $this->assertChange($changeSet->changes[2], 'rating', MetadataChangeType::create, null, 5);
    }

    public function testTracksEachExplicitTranslationWithoutApplyingFallbacks(): void
    {
        $before = new ExtraMetadata()
            ->withLocalized('title', 'de', 'München')
            ->withLocalized('title', 'en', 'Munich')
            ->withLocalized('alt', 'de', 'Skyline')
            ->withDefaultLocales(['de_CH', 'de'])
        ;

        $after = $before
            ->withLocalized('title', 'de', 'München bei Nacht')
            ->withLocalized('title', 'de_CH', 'München')
            ->withoutLocalized('alt', 'de')
            ->withDefaultLocales(['en'])
        ;

        $changeSet = new MetadataChangeSet($before, $after);

        $this->assertCount(3, $changeSet->changes);
        $this->assertChange($changeSet->changes[0], 'title', MetadataChangeType::update, 'München', 'München bei Nacht', 'de');
        $this->assertChange($changeSet->changes[1], 'title', MetadataChangeType::create, null, 'München', 'de_CH');
        $this->assertChange($changeSet->changes[2], 'alt', MetadataChangeType::delete, 'Skyline', null, 'de');
    }

    public function testIgnoresFieldAndLocaleOrderAndEquivalentObjects(): void
    {
        $before = new ExtraMetadata([
            'track' => new TextTrack('de', TextTrackType::captions),
            'parts' => new LocalizedValue(['de' => new ImportantPart(), 'en' => new ImportantPart()]),
            'options' => ['a' => 1, 'b' => 2],
        ]);

        $after = new ExtraMetadata(
            [
                'options' => ['b' => 2, 'a' => 1],
                'parts' => new LocalizedValue(['en' => new ImportantPart(), 'de' => new ImportantPart()]),
                'track' => new TextTrack('de', TextTrackType::captions),
            ],
            ['en'],
        );

        $this->assertSame([], new MetadataChangeSet($before, $after)->changes);
    }

    public function testDistinguishesNullFromMissingValuesAndComparesScalarsAndListsStrictly(): void
    {
        $changeSet = new MetadataChangeSet(
            new ExtraMetadata(['deleted' => null, 'options' => ['rating' => '1'], 'list' => [1, 2]]),
            new ExtraMetadata(['created' => null, 'options' => ['rating' => 1], 'list' => [2, 1]]),
        );

        $this->assertCount(4, $changeSet->changes);
        $this->assertChange($changeSet->changes[0], 'deleted', MetadataChangeType::delete, null, null);
        $this->assertChange($changeSet->changes[1], 'options', MetadataChangeType::update, ['rating' => '1'], ['rating' => 1]);
        $this->assertChange($changeSet->changes[2], 'list', MetadataChangeType::update, [1, 2], [2, 1]);
        $this->assertChange($changeSet->changes[3], 'created', MetadataChangeType::create, null, null);
    }

    public function testComparesScalarPropertiesOfLocalizedObjectsStrictly(): void
    {
        $beforeValue = (object) ['rating' => '1'];
        $afterValue = (object) ['rating' => 1];

        $before = new ExtraMetadata()->withLocalized('review', 'de', $beforeValue);
        $after = $before->withLocalized('review', 'de', $afterValue);

        $changeSet = new MetadataChangeSet($before, $after);

        $this->assertCount(1, $changeSet->changes);
        $this->assertChange($changeSet->changes[0], 'review', MetadataChangeType::update, $beforeValue, $afterValue, 'de');
    }

    public function testNormalizesEachTranslationAndKeepsOriginalValues(): void
    {
        $beforeValue = (object) ['author' => 'Alice', 'label' => 'A'];
        $afterValue = (object) ['author' => 'Bob', 'label' => 'B'];

        $before = new ExtraMetadata()
            ->withLocalized('credit', 'en', $beforeValue)
            ->withLocalized('credit', 'de', $beforeValue)
        ;

        $after = $before
            ->withLocalized('credit', 'en', (object) ['author' => 'Alice'])
            ->withLocalized('credit', 'de', $afterValue)
        ;

        $field = new MetadataField(
            'credit',
            Localized::of(\stdClass::class),
            normalizeForComparison: static fn (\stdClass $credit): string => $credit->author,
        );

        $changeSet = new MetadataChangeSet($before, $after, ['credit' => $field]);

        $this->assertCount(1, $changeSet->changes);
        $this->assertChange($changeSet->changes[0], 'credit', MetadataChangeType::update, $beforeValue, $afterValue, 'de');
    }

    public function testDistinguishesNullAndMissingFieldsWithoutNormalizingThem(): void
    {
        $field = new MetadataField('credit', normalizeForComparison: trim(...));
        $before = new ExtraMetadata(['credit' => null]);
        $after = new ExtraMetadata(['credit' => '']);

        $changeSet = new MetadataChangeSet($before, $after, ['credit' => $field]);
        $this->assertChange($changeSet->changes[0], 'credit', MetadataChangeType::update, null, '');

        $changeSet = new MetadataChangeSet($before, new ExtraMetadata(), ['credit' => $field]);
        $this->assertChange($changeSet->changes[0], 'credit', MetadataChangeType::delete, null, null);
    }

    private function assertChange(MetadataChange $change, string $field, MetadataChangeType $type, mixed $before, mixed $after, string|null $locale = null): void
    {
        $this->assertSame($field, $change->field);
        $this->assertSame($type, $change->type);
        $this->assertSame($before, $change->before);
        $this->assertSame($after, $change->after);
        $this->assertSame($locale, $change->locale);
    }
}
