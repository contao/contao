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

use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\Image\ImportantPart;

/**
 * @internal
 */
final class ImportantPartMapper implements MetadataMapperInterface
{
    public function getFields(): iterable
    {
        yield new MetadataField('importantPart', ImportantPart::class);
    }

    public function getColumns(): array
    {
        return ['importantPartX', 'importantPartY', 'importantPartWidth', 'importantPartHeight'];
    }

    public function fromDatabase(array $row): ExtraMetadata
    {
        if (
            !isset($row['importantPartX'], $row['importantPartY'], $row['importantPartWidth'], $row['importantPartHeight'])
            || 0.0 === (float) $row['importantPartWidth']
            || 0.0 === (float) $row['importantPartHeight']
        ) {
            return new ExtraMetadata();
        }

        return new ExtraMetadata([
            'importantPart' => new ImportantPart(
                (float) $row['importantPartX'],
                (float) $row['importantPartY'],
                (float) $row['importantPartWidth'],
                (float) $row['importantPartHeight'],
            ),
        ]);
    }

    public function toDatabase(ExtraMetadata $metadata): array
    {
        $part = $metadata->getImportantPart();

        return [
            'importantPartX' => $part?->getX() ?? 0.0,
            'importantPartY' => $part?->getY() ?? 0.0,
            'importantPartWidth' => $part?->getWidth() ?? 0.0,
            'importantPartHeight' => $part?->getHeight() ?? 0.0,
        ];
    }
}
