<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\InsertTag;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @internal
 */
class InsertTagSuggestions
{
    /**
     * @param array<string, string|null> $suggestions
     */
    public function __construct(
        private readonly InsertTagParser $insertTagParser,
        private readonly TranslatorInterface $translator,
        private readonly array $suggestions,
    ) {
    }

    /**
     * @return list<array{label: string, tags: list<array{name: string, snippet: string, label: string}>}>
     */
    public function getAll(): array
    {
        $groups = [];

        foreach ($this->suggestions as $snippet => $group) {
            if (!$this->isAllowed($snippet)) {
                continue;
            }

            $group ??= 'more';
            $name = $this->getName($snippet);

            $groups[$group]['label'] ??= $this->trans('insert_tag_groups.', $group);
            $groups[$group]['tags'][] = ['name' => $name, 'snippet' => $snippet, 'label' => $this->trans('insert_tags.', $name)];
        }

        return array_values($groups);
    }

    private function isAllowed(string $snippet): bool
    {
        preg_match_all('/{{([^:|}]+)/', $snippet, $matches);

        return array_all($matches[1], $this->insertTagParser->hasInsertTag(...));
    }

    private function getName(string $snippet): string
    {
        return str_replace('::*', '', substr($snippet, 2, strpos($snippet, '}}') - 2));
    }

    private function trans(string $prefix, string $key): string
    {
        $label = $this->translator->trans($prefix.$key, [], 'contao_insert_tags');

        return $label !== $prefix.$key ? $label : $key;
    }
}
