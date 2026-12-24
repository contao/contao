<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\File;

use Contao\CoreBundle\Routing\PageFinder;
use Contao\CoreBundle\Util\LocaleUtil;

/**
 * @internal
 */
final readonly class MetadataLocaleProvider
{
    public function __construct(private PageFinder $pageFinder)
    {
    }

    /**
     * @return list<string> The current page locale followed by the root fallback locale
     */
    public function getLocales(): array
    {
        $page = $this->pageFinder->getCurrentPage();

        if (!$page) {
            return [];
        }

        $locales = [LocaleUtil::formatAsLocale($page->language)];

        if (null !== $page->rootFallbackLanguage) {
            $locales[] = LocaleUtil::formatAsLocale($page->rootFallbackLanguage);
        }

        return array_values(array_unique(array_filter($locales)));
    }
}
