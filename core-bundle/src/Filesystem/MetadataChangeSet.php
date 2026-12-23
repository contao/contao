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
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataField;

/**
 * Compares two complete metadata snapshots without resolving locale fallbacks or
 * converting values to their storage representation.
 *
 * Fields can normalize individual values for comparison. By default, scalars are
 * compared strictly. List order matters, associative key order does not. Objects
 * of the same class are compared recursively by the properties exposed by an
 * array cast. This requires immutable, acyclic values whose properties fully
 * represent their logical state.
 *
 * @experimental
 */
final readonly class MetadataChangeSet
{
    /**
     * @var list<MetadataChange>
     */
    public array $changes;

    /**
     * @param array<string, MetadataField> $fields Field definitions keyed by name
     */
    public function __construct(
        public ExtraMetadata $before,
        public ExtraMetadata $after,
        array $fields = [],
    ) {
        $this->changes = iterator_to_array(self::compare($before->all(), $after->all(), $fields), false);
    }

    /**
     * @param array<string, mixed>         $before
     * @param array<string, mixed>         $after
     * @param array<string, MetadataField> $fields
     *
     * @return \Generator<MetadataChange>
     */
    private static function compare(array $before, array $after, array $fields, string|null $field = null): \Generator
    {
        foreach (array_keys($before + $after) as $key) {
            $beforeValue = $before[$key] ?? null;
            $afterValue = $after[$key] ?? null;

            $type = match (true) {
                !\array_key_exists($key, $before) => MetadataChangeType::create,
                !\array_key_exists($key, $after) => MetadataChangeType::delete,
                default => MetadataChangeType::update,
            };

            if (
                null === $field
                && ($beforeValue instanceof LocalizedValue || MetadataChangeType::create === $type)
                && ($afterValue instanceof LocalizedValue || MetadataChangeType::delete === $type)
            ) {
                yield from self::compare($beforeValue?->all() ?? [], $afterValue?->all() ?? [], $fields, $key);

                continue;
            }

            $name = $field ?? $key;
            $normalize = $fields[$name]->normalizeForComparison ?? null;

            if (MetadataChangeType::update === $type && self::equals($beforeValue, $afterValue, $normalize)) {
                continue;
            }

            yield new MetadataChange($name, $type, $beforeValue, $afterValue, null === $field ? null : $key);
        }
    }

    private static function equals(mixed $before, mixed $after, \Closure|null $normalize = null): bool
    {
        if ($before === $after) {
            return true;
        }

        if ($normalize && null !== $before && null !== $after) {
            return self::equals($normalize($before), $normalize($after));
        }

        // Compare value objects by their stored properties, including private ones.
        // PHP's loose object comparison would coerce scalar properties.
        if (\is_object($before) && \is_object($after) && $before::class === $after::class && !$before instanceof \Closure) {
            $before = (array) $before;
            $after = (array) $after;
        }

        if (!\is_array($before) || !\is_array($after) || \count($before) !== \count($after) || array_is_list($before) !== array_is_list($after)) {
            return false;
        }

        foreach ($before as $key => $value) {
            if (!\array_key_exists($key, $after) || !self::equals($value, $after[$key])) {
                return false;
            }
        }

        return true;
    }
}
