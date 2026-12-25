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
 * Dispatched after the metadata mappers have read the record.
 *
 * @deprecated Deprecated since Contao 6.1, to be removed in Contao 7;
 *             use \Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataMapperInterface::fromDatabase() instead.
 */
class RetrieveDbafsMetadataEvent extends AbstractDbafsMetadataEvent
{
    public function set(string $metadataKey, mixed $metadataValue): void
    {
        $this->extraMetadata = $this->getExtraMetadata()->with($metadataKey, $metadataValue);
    }
}
