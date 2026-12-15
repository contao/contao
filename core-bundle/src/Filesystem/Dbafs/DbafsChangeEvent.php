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
 * Reports changes to a virtual filesystem. All paths are relative to that
 * filesystem. Moves across its boundary are reported as creations or deletions.
 *
 * @experimental
 */
class DbafsChangeEvent
{
    /**
     * @param list<string>                                $created
     * @param list<array{path: string, newPath?: string}> $updated
     * @param list<string>                                $deleted
     */
    public function __construct(
        private readonly array $created,
        private readonly array $updated,
        private readonly array $deleted,
    ) {
    }

    /**
     * @return list<string>
     */
    public function getCreatedPaths(): array
    {
        return $this->created;
    }

    /**
     * @return list<array{path: string, newPath?: string}>
     */
    public function getUpdatedPaths(): array
    {
        return $this->updated;
    }

    /**
     * @return list<string>
     */
    public function getDeletedPaths(): array
    {
        return $this->deleted;
    }

    /**
     * @return list<string>
     */
    public function getAffectedPaths(): array
    {
        return array_values(array_unique([
            ...$this->created,
            ...array_merge(...array_map(
                static fn (array $item): array => isset($item['newPath']) ? [$item['path'], $item['newPath']] : [$item['path']],
                $this->updated,
            )),
            ...$this->deleted,
        ]));
    }
}
