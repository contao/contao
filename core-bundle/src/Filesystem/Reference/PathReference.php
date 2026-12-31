<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Filesystem\Reference;

use Symfony\Component\Filesystem\Path;

/**
 * A path relative to a filesystem root. The filesystem identity is shared by all
 * views of that filesystem.
 *
 * The URI has the form "vfs:<identity>/<path>", e.g. "vfs:photos/zoo/zebra.jpg".
 * The trailing slash is required for the filesystem root, e.g. "vfs:photos/". The
 * filesystem identity and each path segment are percent-encoded separately, e.g.
 * "vfs:photos%232/Red%20Panda.jpg" for "Red Panda.jpg" in "photos#2".
 *
 * @experimental
 */
final readonly class PathReference
{
    public function __construct(
        public string $identity,
        public string $path,
    ) {
        if ('' === $identity) {
            throw new \InvalidArgumentException('The filesystem identity cannot be empty.');
        }

        if (Path::isAbsolute($path) || str_starts_with($path, '..') || Path::canonicalize($path) !== $path) {
            throw new \InvalidArgumentException(\sprintf('Expected a canonical relative path, got "%s".', $path));
        }
    }

    public function toUri(): string
    {
        return 'vfs:'.rawurlencode($this->identity).'/'.str_replace('%2F', '/', rawurlencode($this->path));
    }
}
