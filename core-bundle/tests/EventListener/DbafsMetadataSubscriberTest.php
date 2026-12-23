<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\EventListener;

use Contao\CoreBundle\EventListener\DbafsMetadataSubscriber;
use Contao\CoreBundle\File\Metadata;
use Contao\CoreBundle\File\TextTrack;
use Contao\CoreBundle\File\TextTrackType;
use Contao\CoreBundle\Filesystem\Dbafs\RetrieveDbafsMetadataEvent;
use Contao\CoreBundle\Filesystem\Dbafs\StoreDbafsMetadataEvent;
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Tests\TestCase;
use Contao\Image\ImportantPart;
use Symfony\Component\Uid\Uuid;

class DbafsMetadataSubscriberTest extends TestCase
{
    public function testSubscribedEvents(): void
    {
        $this->assertSame(
            [
                RetrieveDbafsMetadataEvent::class => 'enhanceMetadata',
                StoreDbafsMetadataEvent::class => 'normalizeMetadata',
            ],
            DbafsMetadataSubscriber::getSubscribedEvents(),
        );
    }

    public function testEnhancesMetadata(): void
    {
        $event = new RetrieveDbafsMetadataEvent('tl_files', $this->getDemoRowData());

        $this->assertEmpty($event->getExtraMetadata()->all());

        new DbafsMetadataSubscriber()->enhanceMetadata($event);

        $extraMetadata = $event->getExtraMetadata();
        $importantPart = $extraMetadata->getImportantPart();

        $this->assertInstanceOf(ImportantPart::class, $importantPart);
        $this->assertSame(0.1, $importantPart->getX());
        $this->assertSame(0.2, $importantPart->getY());
        $this->assertSame(0.3, $importantPart->getWidth());
        $this->assertSame(0.4, $importantPart->getHeight());

        $this->assertSame('my title', $extraMetadata->forLocale('de')->getTitle());
        $this->assertSame(['de' => ['title' => 'my title']], $extraMetadata->getTranslations());
    }

    public function testOnlyEnhancesMetadataOnDefaultTable(): void
    {
        $rowData = [
            'uuid' => Uuid::fromRfc4122('f372c7d8-5aab-11ec-bf63-0242ac130002')->toBinary(),
            'path' => 'path',
        ];

        $event = new RetrieveDbafsMetadataEvent('tl_foo', $rowData);

        new DbafsMetadataSubscriber()->enhanceMetadata($event);

        $this->assertEmpty($event->getExtraMetadata()->all());
    }

    public function testNormalizesMetadata(): void
    {
        $rowData = [
            'uuid' => Uuid::fromRfc4122('f372c7d8-5aab-11ec-bf63-0242ac130002')->toBinary(),
            'path' => 'foo/bar',
        ];

        $event = new StoreDbafsMetadataEvent('tl_files', $rowData, $this->getDemoMetadata());

        $this->assertSame($rowData, $event->getRow());

        new DbafsMetadataSubscriber()->normalizeMetadata($event);

        $this->assertSame($this->getDemoRowData(), $event->getRow());
    }

    public function testOnlyNormalizesMetadataOnDefaultTable(): void
    {
        $rowData = [
            'uuid' => Uuid::fromRfc4122('f372c7d8-5aab-11ec-bf63-0242ac130002')->toBinary(),
            'path' => 'foo/bar',
        ];

        $event = new StoreDbafsMetadataEvent('tl_foo', $rowData);

        new DbafsMetadataSubscriber()->normalizeMetadata($event);

        $this->assertSame($rowData, $event->getRow());
    }

    public function testRoundTripsCustomTranslationsWithoutPersistingFallbacks(): void
    {
        $row = $this->getDemoRowData();
        $row['meta'] = serialize(['de' => ['title' => 'München'], 'en' => ['title' => 'Munich', 'custom' => 'Skyline']]);

        $read = new RetrieveDbafsMetadataEvent('tl_files', $row);

        $subscriber = new DbafsMetadataSubscriber();
        $subscriber->enhanceMetadata($read);

        $metadata = $read->getExtraMetadata();
        $this->assertSame('Skyline', $metadata->forLocale('de', 'en')->get('custom'));

        $write = new StoreDbafsMetadataEvent('tl_files', ['uuid' => $row['uuid'], 'path' => $row['path']], $metadata);
        $subscriber->normalizeMetadata($write);

        $this->assertSame($row, $write->getRow());
    }

    private function getDemoRowData(): array
    {
        return [
            'uuid' => Uuid::fromRfc4122('f372c7d8-5aab-11ec-bf63-0242ac130002')->toBinary(),
            'path' => 'foo/bar',
            'importantPartX' => 0.1,
            'importantPartY' => 0.2,
            'importantPartWidth' => 0.3,
            'importantPartHeight' => 0.4,
            'textTrackLanguage' => 'de',
            'textTrackType' => TextTrackType::captions->value,
            'meta' => serialize([
                'de' => [Metadata::VALUE_TITLE => 'my title'],
            ]),
        ];
    }

    private function getDemoMetadata(): ExtraMetadata
    {
        return new ExtraMetadata([
            'importantPart' => new ImportantPart(0.1, 0.2, 0.3, 0.4),
            'textTrack' => new TextTrack('de', TextTrackType::captions),
        ])->withLocalized('title', 'de', 'my title');
    }
}
