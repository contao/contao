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
        if ($language) {
            $textTrack = new TextTrack($language, TextTrackType::tryFrom($row['textTrackType'] ?? ''));
            $event->set('textTrack', $textTrack);
        }

        $translations = StringUtil::deserialize($row['meta'] ?? null, true);
        $event->setDefaultLocales($this->getDefaultLocales());

        foreach (new ExtraMetadata()->withTranslations($translations)->all() as $key => $value) {
            // TODO: Validate key ownership during mapper registration to prevent
            // silent overwrites.
            if ($event->getExtraMetadata()->has($key)) {
                throw new \LogicException(\sprintf('The metadata key "%s" is already in use.', $key));
            }

            $event->set($key, $value);
        }
    }

    public function normalizeMetadata(StoreDbafsMetadataEvent $event): void
    {
        if (!$this->supports($event)) {
            return;
        }

        $extraMetadata = $event->getExtraMetadata();
        $importantPart = $extraMetadata['importantPart'] ?? null;
        $textTrack = $extraMetadata['textTrack'] ?? null;

        if ($importantPart instanceof ImportantPart) {
            $event->set('importantPartX', $importantPart->getX());
            $event->set('importantPartY', $importantPart->getY());
            $event->set('importantPartWidth', $importantPart->getWidth());
            $event->set('importantPartHeight', $importantPart->getHeight());
        }

        if ($textTrack instanceof TextTrack) {
            $event->set('textTrackLanguage', $textTrack->getSourceLanguage());
            $event->set('textTrackType', $textTrack->getType()->value);
        }

        if ($translations = $extraMetadata->getTranslations()) {
            $event->set('meta', serialize($translations));
        }
    }

    public static function getSubscribedEvents(): array
    {
        return [
            RetrieveDbafsMetadataEvent::class => 'enhanceMetadata',
            StoreDbafsMetadataEvent::class => 'normalizeMetadata',
        ];
    }

    private function supports(AbstractDbafsMetadataEvent $event): bool
    {
        return 'tl_files' === $event->getTable();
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
