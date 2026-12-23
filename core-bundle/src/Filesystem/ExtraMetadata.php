<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Filesystem;

use Contao\CoreBundle\File\LocalizedValue;
use Contao\CoreBundle\File\Metadata;
use Contao\CoreBundle\File\MetadataBag;
use Contao\CoreBundle\File\TextTrack;
use Contao\Image\ImportantPart;

/**
 * An immutable collection of arbitrary metadata associated with a filesystem item.
 *
 * The available entries depend on the underlying filesystem and its
 * configuration. Even entries with dedicated getters may be absent.
 *
 * @experimental
 *
 * @implements \ArrayAccess<string, mixed>
 */
final readonly class ExtraMetadata implements \ArrayAccess
{
    private const array DEPRECATED_KEYS = ['metadata' => '5.5', 'localized' => '6.1'];

    /**
     * @var array<string, mixed>
     */
    private array $values;

    /**
     * @var list<string>
     *
     * @internal
     */
    public array $defaultLocales;

    /**
     * Distinguishes clearing translations from omitting them in a partial write.
     * TODO: Remove this flag once setExtraMetadata() replaces all metadata.
     *
     * @internal
     */
    public bool $replaceTranslations;

    /**
     * Create a collection of metadata. Localized fields use a LocalizedValue, e.g.
     * ['title' => new LocalizedValue(['de' => 'München', 'en' => 'Munich'])].
     *
     * @param array<string, mixed> $values         Values keyed by field name
     * @param list<string>         $defaultLocales Locales in fallback order, e.g. ['de_CH', 'de', 'en']
     */
    public function __construct(array $values = [], array $defaultLocales = [], bool $replaceTranslations = false)
    {
        foreach (array_intersect_key($values, self::DEPRECATED_KEYS) as $key => $bag) {
            // TODO: remove reserved keys in Contao 7
            if (!$bag instanceof MetadataBag) {
                throw new \InvalidArgumentException(\sprintf('The metadata key "%s" is reserved.', $key));
            }

            trigger_deprecation('contao/core-bundle', self::DEPRECATED_KEYS[$key], 'Using the key "%s" to set localized metadata is deprecated and will no longer work in Contao 7. Use "withLocalized()" instead.', $key);

            unset($values[$key]);

            $replaceTranslations = true;

            $defaultLocales = $defaultLocales ?: $bag->getDefaultLocales();
            $translations = array_map(static fn (Metadata $metadata) => array_diff_key($metadata->all(), [Metadata::VALUE_UUID => null]), $bag->all());
            $values = self::addTranslations($values, $translations);
        }

        $this->values = $values;
        $this->defaultLocales = $defaultLocales;
        $this->replaceTranslations = $replaceTranslations;
    }

    public function get(string $key): mixed
    {
        if (isset(self::DEPRECATED_KEYS[$key])) {
            trigger_deprecation('contao/core-bundle', self::DEPRECATED_KEYS[$key], 'Using the key "%s" to get localized metadata is deprecated and will no longer work in Contao 7. Use "getDefault()" or "forLocale()" instead.', $key);

            return $this->createMetadataBag();
        }

        return $this->values[$key] ?? null;
    }

    public function has(string $key): bool
    {
        return isset(self::DEPRECATED_KEYS[$key]) || \array_key_exists($key, $this->values);
    }

    public function with(string $key, mixed $value): self
    {
        return new self([...$this->values, $key => $value], $this->defaultLocales, $this->replaceTranslations);
    }

    public function without(string $key): self
    {
        $values = $this->values;
        unset($values[$key]);

        return new self($values, $this->defaultLocales, $this->replaceTranslations || ($this->values[$key] ?? null) instanceof LocalizedValue);
    }

    public function withLocalized(string $key, string $locale, mixed $value): self
    {
        $field = $this->get($key);

        if ($this->has($key) && !$field instanceof LocalizedValue) {
            throw new \LogicException(\sprintf('The field "%s" is not localized.', $key));
        }

        return $this->with($key, ($field ?? new LocalizedValue())->with($locale, $value));
    }

    public function withoutLocalized(string $key, string $locale): self
    {
        $field = $this->get($key);

        if (!$field instanceof LocalizedValue || !$field->has($locale)) {
            return $this;
        }

        $field = $field->without($locale);

        return $field->all() ? $this->with($key, $field) : $this->without($key);
    }

    /**
     * Replaces all localized fields, retaining the non-localized values. Each locale
     * maps to its translated fields, e.g. ['de' => ['title' => 'München'], 'en' =>
     * ['title' => 'Munich']].
     *
     * @param array<string, array<string, mixed>> $translations Fields grouped by locale
     *
     * @internal
     */
    public function withTranslations(array $translations): self
    {
        $values = array_filter($this->values, static fn ($value) => !$value instanceof LocalizedValue);

        return new self(self::addTranslations($values, $translations), $this->defaultLocales, true);
    }

    /**
     * @deprecated Deprecated since Contao 6.1, to be removed in Contao 7;
     *             use getDefault() or forLocale() instead.
     */
    public function getLocalized(): MetadataBag
    {
        trigger_deprecation('contao/core-bundle', '6.1', 'Using "%s()" is deprecated and will no longer work in Contao 7. Use "getDefault()" or "forLocale()" instead.', __METHOD__);

        return $this->createMetadataBag();
    }

    /**
     * @param list<string> $locales
     *
     * @internal
     */
    public function withDefaultLocales(array $locales): self
    {
        return $locales === $this->defaultLocales ? $this : new self($this->values, $locales, $this->replaceTranslations);
    }

    public function getDefault(): Metadata
    {
        return $this->forLocale(...$this->defaultLocales);
    }

    public function forLocale(string ...$locales): Metadata
    {
        $values = $this->values;

        foreach ($values as $key => $value) {
            if (!$value instanceof LocalizedValue) {
                continue;
            }

            $locale = array_find($locales, $value->has(...));

            if (null === $locale) {
                unset($values[$key]);
            } else {
                $values[$key] = $value->get($locale);
            }
        }

        return new Metadata($values);
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->values;
    }

    /**
     * Returns only explicit translations, grouped by locale for storage and serialization.
     *
     * @return array<string, array<string, mixed>>
     *
     * @internal
     */
    public function getTranslations(): array
    {
        $translations = [];

        foreach ($this->values as $key => $field) {
            if ($field instanceof LocalizedValue) {
                foreach ($field->all() as $locale => $value) {
                    $translations[$locale][$key] = $value;
                }
            }
        }

        return $translations;
    }

    /**
     * Returns the track information for a video text track file, if available.
     */
    public function getTextTrack(): TextTrack|null
    {
        return $this->get('textTrack');
    }

    /**
     * Returns the important part of an image, if available.
     */
    public function getImportantPart(): ImportantPart|null
    {
        return $this->get('importantPart');
    }

    public function offsetExists(mixed $offset): bool
    {
        return \is_string($offset) && $this->has($offset);
    }

    public function offsetGet(mixed $offset): mixed
    {
        if (!$this->offsetExists($offset)) {
            throw new \OutOfBoundsException(\sprintf('The key "%s" does not exist in this extra metadata bag.', $offset));
        }

        return $this->get($offset);
    }

    public function offsetSet(mixed $offset, mixed $value): never
    {
        throw new \RuntimeException('Setting metadata is not supported in this extra metadata bag.');
    }

    public function offsetUnset(mixed $offset): never
    {
        throw new \RuntimeException('Unsetting metadata is not supported in this extra metadata bag.');
    }

    /**
     * @param array<string, mixed>                $values
     * @param array<string, array<string, mixed>> $translations Fields grouped by locale
     *
     * @return array<string, mixed>
     */
    private static function addTranslations(array $values, array $translations): array
    {
        $fields = [];

        foreach ($translations as $locale => $translation) {
            foreach ($translation as $key => $value) {
                if (isset(self::DEPRECATED_KEYS[$key]) || \array_key_exists($key, $values)) {
                    throw new \InvalidArgumentException(\sprintf('The field "%s" is not localized.', $key));
                }

                $fields[$key][$locale] = $value;
            }
        }

        return $values + array_map(static fn ($values) => new LocalizedValue($values), $fields);
    }

    private function createMetadataBag(): MetadataBag
    {
        return new MetadataBag(array_map(static fn ($values) => new Metadata($values), $this->getTranslations()), $this->defaultLocales);
    }
}
