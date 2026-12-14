<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\EventListener;

use Contao\CoreBundle\File\Metadata;
use Contao\CoreBundle\File\MetadataBag;
use Contao\CoreBundle\File\TextTrack;
use Contao\CoreBundle\File\TextTrackType;
use Contao\CoreBundle\Filesystem\Dbafs\AbstractDbafsMetadataEvent;
use Contao\CoreBundle\Filesystem\Dbafs\RetrieveDbafsMetadataEvent;
use Contao\CoreBundle\Filesystem\Dbafs\StoreDbafsMetadataEvent;
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Util\LocaleUtil;
use Contao\Image\ImportantPart;
use Contao\PageModel;
use Contao\StringUtil;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Maps file metadata to and from the columns of tl_files.
 *
 * @internal
 */
class DbafsMetadataSubscriber implements EventSubscriberInterface
{
    /**
     * @var array<string>|null
     */
    private array|null $defaultLocales = null;

    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    public function enhanceMetadata(RetrieveDbafsMetadataEvent $event): void
    {
        if (!$this->supports($event)) {
            return;
        }

        $row = $event->getRow();

        // Add important part
        if (
            null !== ($x = $row['importantPartX'] ?? null)
            && null !== ($y = $row['importantPartY'] ?? null)
            && null !== ($width = $row['importantPartWidth'] ?? null)
            && null !== ($height = $row['importantPartHeight'] ?? null)
        ) {
            $importantPart = new ImportantPart((float) $x, (float) $y, (float) $width, (float) $height);
            $event->set('importantPart', $importantPart);
        }

        $language = $row['textTrackLanguage'] ?? null;

        // Add text track information
        if ($language || !empty($row['textTrackType'])) {
            $textTrack = new TextTrack($language ?? '', TextTrackType::tryFrom($row['textTrackType'] ?? ''));
            $event->set('textTrack', $textTrack);
        }

        // Add localized metadata
        $localizedMetadata = array_map(
            static fn ($data) => new Metadata([Metadata::VALUE_UUID => $event->getUuid()->toRfc4122(), ...$data]),
            StringUtil::deserialize($row['meta'] ?? null, true),
        );

        $event->set('localized', new MetadataBag($localizedMetadata, $this->getDefaultLocales()));
    }

    public function normalizeMetadata(StoreDbafsMetadataEvent $event): void
    {
        if (!$this->supports($event)) {
            return;
        }

        $metadata = $event->getExtraMetadata();
        $localized = $metadata['localized'] ?? null;

        if ($localized instanceof MetadataBag) {
            $recordUuid = $event->getUuid()->toRfc4122();

            foreach ($localized->all() as $value) {
                if (null !== ($uuid = $value->getUuid()) && $uuid !== $recordUuid) {
                    throw new \LogicException(\sprintf('The UUID stored in the file metadata (%s) does not match the one of the record (%s).', $uuid, $recordUuid));
                }
            }
        }

        $changes = self::getChangedFields($event->currentMetadata, $metadata);

        if (isset($changes['meta'])) {
            $changes['meta'] = serialize($changes['meta']);
        }

        foreach ($changes as $field => $value) {
            $event->set($field, $value);
        }
    }

    /**
     * Authorization and persistence must agree on which tl_files fields change. Only
     * compare fields included in the update.
     *
     * @return array<string, mixed>
     */
    public static function getChangedFields(ExtraMetadata|null $current, ExtraMetadata $proposed): array
    {
        $changes = self::getFields($proposed);
        $previous = $current ? self::getFields($current) : [];

        // An absent track has no language or type
        if ($current) {
            $previous += ['textTrackLanguage' => '', 'textTrackType' => null];
        }

        foreach ($changes as $field => $value) {
            if (\array_key_exists($field, $previous) && $previous[$field] === $value) {
                unset($changes[$field]);
            }
        }

        return $changes;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            RetrieveDbafsMetadataEvent::class => ['enhanceMetadata'],
            StoreDbafsMetadataEvent::class => ['normalizeMetadata'],
        ];
    }

    private function supports(AbstractDbafsMetadataEvent $event): bool
    {
        return 'tl_files' === $event->getTable();
    }

    /**
     * @return array<string, mixed>
     */
    private static function getFields(ExtraMetadata $metadata): array
    {
        $row = [];

        if (($importantPart = $metadata->get('importantPart')) instanceof ImportantPart) {
            $row['importantPartX'] = $importantPart->getX();
            $row['importantPartY'] = $importantPart->getY();
            $row['importantPartWidth'] = $importantPart->getWidth();
            $row['importantPartHeight'] = $importantPart->getHeight();
        }

        if (($textTrack = $metadata->get('textTrack')) instanceof TextTrack) {
            $row['textTrackLanguage'] = $textTrack->getSourceLanguage();
            $row['textTrackType'] = $textTrack->getType()?->value;
        }

        if (null !== ($localized = $metadata->getLocalizedValues())) {
            $row['meta'] = $localized;
        }

        return $row;
    }

    private function getDefaultLocales(): array
    {
        if (null !== $this->defaultLocales) {
            return $this->defaultLocales;
        }

        $page = $this->requestStack->getCurrentRequest()?->attributes->get('pageModel');

        if (!$page instanceof PageModel) {
            return [];
        }

        $locales = [LocaleUtil::formatAsLocale($page->language)];

        if (null !== $page->rootFallbackLanguage) {
            $locales[] = LocaleUtil::formatAsLocale($page->rootFallbackLanguage);
        }

        return $this->defaultLocales = array_unique(array_filter($locales));
    }
}
