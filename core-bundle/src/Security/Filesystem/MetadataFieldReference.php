<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Security\Filesystem;

use Contao\CoreBundle\Filesystem\Reference\PathReference;

/**
 * A logical metadata field on a filesystem resource, independent of its value.
 *
 * @experimental
 */
final readonly class MetadataFieldReference
{
    public function __construct(
        public PathReference $reference,
        public string $field,
    ) {
    }
}
