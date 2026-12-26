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

use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataChangeSet;
use Contao\CoreBundle\Filesystem\Reference\PathReference;

/**
 * The logical metadata changes proposed for a filesystem resource.
 *
 * @experimental
 */
final readonly class MetadataUpdate
{
    public function __construct(
        public PathReference $reference,
        public MetadataChangeSet $changeSet,
    ) {
    }
}
