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

use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Uid\Uuid;

/**
 * Addresses a resource through a particular filesystem instance, including its
 * decorators. The instance does not have to be registered.
 *
 * @experimental
 */
final readonly class FilesystemReference
{
    public Uuid|string $location;

    public function __construct(
        public VirtualFilesystemInterface $filesystem,
        Uuid|string $location,
    ) {
        if (\is_string($location)) {
            $location = Path::canonicalize($location);

            if (Path::isAbsolute($location) || str_starts_with($location, '..')) {
                throw new \InvalidArgumentException(\sprintf('Expected a relative filesystem path, got "%s".', $location));
            }
        }

        $this->location = $location;
    }
}
