<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\DataContainer;

use Contao\CoreBundle\EventListener\DataContainer\ContentElementTypeListener;

/**
 * @internal
 *
 * @phpstan-type ElementType array{type: string, icon: string, preview: string|null}
 */
class ElementTypes
{
    /**
     * @param array<string, string> $backendIcons
     */
    public function __construct(
        private readonly ContentElementTypeListener $contentElementTypeListener,
        private readonly array $backendIcons,
    ) {
    }

    /**
     * @return array<string, list<ElementType>>
     */
    public function getAllowed(string|null $ptable, int|null $pid): array
    {
        return array_map(
            fn (array $types) => array_map($this->get(...), $types),
            $this->contentElementTypeListener->getAllowedElements($ptable, $pid),
        );
    }

    /**
     * @return ElementType
     */
    public function get(string $type): array
    {
        $eval = $GLOBALS['TL_DCA']['tl_content']['fields']['type']['eval'] ?? [];
        $icon = "content_element_$type.svg";

        return [
            'type' => $type,
            'icon' => $eval['icons'][$type] ?? (isset($this->backendIcons[$icon]) ? $icon : 'content_element_default.svg'),
            'preview' => $eval['previews'][$type] ?? null,
        ];
    }
}
