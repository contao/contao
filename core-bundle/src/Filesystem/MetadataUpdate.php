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

/**
 * @experimental
 */
final readonly class MetadataUpdate
{
    public function __construct(
        public string $path,
        public ExtraMetadata $current,
        public ExtraMetadata $proposed,
    ) {
    }
}
