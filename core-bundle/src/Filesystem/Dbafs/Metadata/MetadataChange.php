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
 * A change to a logical field or one of its explicit translations.
 *
 * @experimental
 */
final readonly class MetadataChange
{
    /**
     * The change type distinguishes a missing value from an explicit null. The locale
     * is null for a non-localized field.
     *
     * @internal
     */
    public function __construct(
        public string $field,
        public MetadataChangeType $type,
        public mixed $before,
        public mixed $after,
        public string|null $locale = null,
    ) {
    }
}
