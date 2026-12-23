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
     */
    public function __construct(
        public string $name,
        public Localized|string $type = 'string',
    ) {
    }
}
