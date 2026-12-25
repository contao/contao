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

use Contao\CoreBundle\File\TextTrack;
use Contao\CoreBundle\File\TextTrackType;
use Contao\CoreBundle\Filesystem\ExtraMetadata;

/**
 * @internal
 */
final class TextTrackMapper implements MetadataMapperInterface
{
    public function getFields(): iterable
    {
        yield new MetadataField('textTrack', TextTrack::class);
    }

    public function getColumns(): array
    {
        return ['textTrackLanguage', 'textTrackType'];
    }

    public function fromDatabase(array $row): ExtraMetadata
    {
        if (!$language = $row['textTrackLanguage'] ?? null) {
            return new ExtraMetadata();
        }

        return new ExtraMetadata([
            'textTrack' => new TextTrack($language, TextTrackType::tryFrom($row['textTrackType'] ?? '')),
        ]);
    }

    public function toDatabase(ExtraMetadata $metadata): array
    {
        $track = $metadata->getTextTrack();

        return [
            'textTrackLanguage' => $track?->getSourceLanguage() ?? '',
            'textTrackType' => $track?->getType()?->value,
        ];
    }
}
