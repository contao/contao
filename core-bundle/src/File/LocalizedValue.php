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

/**
 * @experimental
 *
 * @template T
 */
final readonly class LocalizedValue
{
    /**
     * @param array<string, T> $values Values keyed by locale, e.g. ['de' => 'München', 'en' => 'Munich']
     */
    public function __construct(private array $values = [])
    {
    }

    /**
     * @return T|null
     */
    public function get(string ...$locales): mixed
    {
        foreach ($locales as $locale) {
            if ($this->has($locale)) {
                return $this->values[$locale];
            }
        }

        return null;
    }

    public function has(string $locale): bool
    {
        return \array_key_exists($locale, $this->values);
    }

    /**
     * @param T $value
     *
     * @return self<T>
     */
    public function with(string $locale, mixed $value): self
    {
        return new self([...$this->values, $locale => $value]);
    }

    /**
     * @return self<T>
     */
    public function without(string $locale): self
    {
        $values = $this->values;
        unset($values[$locale]);

        return new self($values);
    }

    /**
     * @return array<string, T> Values keyed by locale
     */
    public function all(): array
    {
        return $this->values;
    }
}
