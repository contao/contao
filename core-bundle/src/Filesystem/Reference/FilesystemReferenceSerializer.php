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

use Contao\CoreBundle\Filesystem\Dbafs\DbafsManager;
use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;
use Contao\CoreBundle\Filesystem\VirtualFilesystemRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * Serializes a location as "vfs:animals/zebra.jpg" or "vfs:<uuid>". A URI
 * identifies the resource independently of the view used to select it.
 *
 * @experimental
 */
final readonly class FilesystemReferenceSerializer
{
    public function __construct(
        private VirtualFilesystemRegistry $registry,
        private DbafsManager $dbafsManager,
    ) {
    }

    public function serialize(FilesystemReference $reference): string
    {
        $identity = $this->registry->getIdentity($reference->filesystem);

        if ($reference->location instanceof Uuid) {
            return 'vfs:'.$reference->location->toRfc4122();
        }

        return new PathReference($identity, $reference->location)->toUri();
    }

    /**
     * Pass a specific view to retain its restrictions. Without one, the canonical
     * filesystem is selected, which may have unrestricted access.
     */
    public function deserialize(string $uri, VirtualFilesystemInterface|null $filesystem = null): FilesystemReference
    {
        if (!str_starts_with($uri, 'vfs:')) {
            throw new \InvalidArgumentException(\sprintf('Invalid filesystem reference "%s".', $uri));
        }

        $identifier = substr($uri, 4);

        if (Uuid::isValid($identifier)) {
            $uuid = Uuid::fromString($identifier);

            if (!$filesystem) {
                $filesystem = $this->dbafsManager->getFilesystem($uuid);
            } else {
                // A UUID can belong to another DBAFS covering the same resource.
                $filesystem->resolveUuid($uuid);
            }

            return new FilesystemReference($filesystem, $uuid);
        }

        if (!str_contains($identifier, '/')) {
            throw new \InvalidArgumentException(\sprintf('Invalid filesystem reference "%s".', $uri));
        }

        [$identity, $path] = explode('/', $identifier, 2);
        $reference = new PathReference(rawurldecode($identity), rawurldecode($path));

        // Only accept the canonical encoding, including literal path separators.
        if ($reference->toUri() !== $uri) {
            throw new \InvalidArgumentException(\sprintf('Invalid filesystem reference "%s".', $uri));
        }

        if (!$filesystem) {
            $filesystem = $this->registry->getCanonical($reference->identity);
        } elseif ($this->registry->getIdentity($filesystem) !== $reference->identity) {
            throw new \InvalidArgumentException('The reference belongs to a different filesystem.');
        }

        return new FilesystemReference($filesystem, $reference->path);
    }
}
