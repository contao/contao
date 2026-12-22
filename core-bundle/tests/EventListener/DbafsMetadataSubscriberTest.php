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
use Contao\PageModel;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Uid\Uuid;

class DbafsMetadataSubscriberTest extends TestCase
{
    public function testSubscribedEvents(): void
    {
        $subscriber = $this->getDbafsMetadataSubscriber();

        $this->assertSame(
            [
                RetrieveDbafsMetadataEvent::class => 'enhanceMetadata',
                StoreDbafsMetadataEvent::class => 'normalizeMetadata',
            ],
            $subscriber::getSubscribedEvents(),
        );
    }

    public function testEnhancesMetadata(): void
    {
        $event = new RetrieveDbafsMetadataEvent('tl_files', $this->getDemoRowData());

        $this->assertEmpty($event->getExtraMetadata()->all());

        $this->getDbafsMetadataSubscriber()->enhanceMetadata($event);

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

        $this->getDbafsMetadataSubscriber()->enhanceMetadata($event);

        $this->assertEmpty($event->getExtraMetadata()->all());
    }

    public function testResolvesDefaultLocales(): void
    {
        $pageModel = $this->createClassWithPropertiesStub(PageModel::class);
        $pageModel->language = 'fr';
        $pageModel->rootFallbackLanguage = 'de';

        $request = new Request();
        $request->attributes->set('pageModel', $pageModel);

        $requestStack = $this->createStub(RequestStack::class);
        $requestStack
            ->method('getCurrentRequest')
            ->willReturn($request)
        ;

        $event = new RetrieveDbafsMetadataEvent('tl_files', $this->getDemoRowData());

        $this->getDbafsMetadataSubscriber($requestStack)->enhanceMetadata($event);

        $this->assertSame('my title', $event->getExtraMetadata()->getDefault()->getTitle());
    }

    public function testNormalizesMetadata(): void
    {
        $rowData = [
            'uuid' => Uuid::fromRfc4122('f372c7d8-5aab-11ec-bf63-0242ac130002')->toBinary(),
            'path' => 'foo/bar',
        ];

        $event = new StoreDbafsMetadataEvent('tl_files', $rowData, $this->getDemoMetadata());

        $this->assertSame($rowData, $event->getRow());

        $this->getDbafsMetadataSubscriber()->normalizeMetadata($event);

        $this->assertSame($this->getDemoRowData(), $event->getRow());
    }

    public function testOnlyNormalizesMetadataOnDefaultTable(): void
    {
        $rowData = [
            'uuid' => Uuid::fromRfc4122('f372c7d8-5aab-11ec-bf63-0242ac130002')->toBinary(),
            'path' => 'foo/bar',
        ];

        $event = new StoreDbafsMetadataEvent('tl_foo', $rowData);

        $this->getDbafsMetadataSubscriber()->normalizeMetadata($event);

        $this->assertSame($rowData, $event->getRow());
    }

    public function testRoundTripsCustomTranslationsWithoutPersistingFallbacks(): void
    {
        $row = $this->getDemoRowData();
        $row['meta'] = serialize(['de' => ['title' => 'München'], 'en' => ['title' => 'Munich', 'custom' => 'Skyline']]);

        $read = new RetrieveDbafsMetadataEvent('tl_files', $row);

        $subscriber = $this->getDbafsMetadataSubscriber();
        $subscriber->enhanceMetadata($read);

        $metadata = $read->getExtraMetadata();
        $this->assertSame('Skyline', $metadata->forLocale('de', 'en')->get('custom'));

        $write = new StoreDbafsMetadataEvent('tl_files', ['uuid' => $row['uuid'], 'path' => $row['path']], $metadata);
        $subscriber->normalizeMetadata($write);

        $this->assertSame($row, $write->getRow());
    }

    private function getDbafsMetadataSubscriber(RequestStack|null $requestStack = null): DbafsMetadataSubscriber
    {
        return new DbafsMetadataSubscriber(
            $requestStack ?? $this->createStub(RequestStack::class),
        );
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
