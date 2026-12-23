<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Filesystem\Dbafs;

/**
 * Dispatched when applying metadata changes. Writes to columns reserved by
 * the DBAFS or managed by a metadata mapper are ignored.
 *
 * @experimental
 */
class StoreDbafsMetadataEvent extends AbstractDbafsMetadataEvent
{
    public function set(string $rowKey, mixed $rowValue): void
    {
        $this->row[$rowKey] = $rowValue;
    }
}
