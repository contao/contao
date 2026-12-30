<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Filesystem\Dbafs\Metadata;

/**
 * @experimental
 */
final readonly class MetadataField
{
    /**
     * The type describes the PHP value returned by ExtraMetadata::get() when the
     * field is present. For localized fields, specify the type of each translation.
     *
     *     new MetadataField('copyright'); // string (default)
     *     new MetadataField('rating', 'int'); // int
     *     new MetadataField('location', Location::class); // Location
     *     new MetadataField('title', Localized::of('string')); // LocalizedValue<string>
     *     new MetadataField('credit', Localized::of(Credit::class)); // LocalizedValue<Credit>
     *
     * By default, change detection compares all properties of immutable, acyclic
     * value objects, including private ones. To exclude derived data such as a cached
     * label, return a stable representation of everything the mapper stores:
     *
     *     new MetadataField('location', Location::class, normalizeForComparison: static fn (Location $location): array => [
     *         $location->latitude,
     *         $location->longitude,
     *     ]);
     *
     * The callback receives a single non-null value, one translation at a time for
     * localized fields. Changes and mappers retain the original values.
     */
    public function __construct(
        public string $name,
        public Localized|string $type = 'string',
        public \Closure|null $normalizeForComparison = null,
    ) {
    }
}
