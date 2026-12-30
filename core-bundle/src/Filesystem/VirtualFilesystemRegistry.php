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

use Psr\Container\ContainerInterface;

/**
 * Looks up filesystem views by registry key. Several views can share a filesystem
 * identity, e.g. "files" and "files#readonly".
 *
 * @experimental
 */
class VirtualFilesystemRegistry
{
    /**
     * @internal
     *
     * @param array<string, array<string, mixed>> $tags
     */
    public function __construct(
        private readonly ContainerInterface $filesystems,
        private readonly array $tags,
        private readonly ContainerInterface|null $initialized = null,
    ) {
    }

    public function get(string $identifier): VirtualFilesystemInterface
    {
        if (!$this->has($identifier)) {
            throw new \InvalidArgumentException(\sprintf('A virtual filesystem with the name "%s" does not exist.', $identifier));
        }

        return $this->filesystems->get($identifier);
    }

    /**
     * Returns the registry key of this exact view, or null for anonymous views.
     */
    public function getName(VirtualFilesystemInterface $filesystem): string|null
    {
        foreach ($this->findNames($filesystem) as $name) {
            return $name;
        }

        return null;
    }

    public function getIdentity(VirtualFilesystemInterface $filesystem): string
    {
        $identity = null;

        foreach ($this->findNames($filesystem) as $key) {
            $candidate = $this->tags[$key]['identity'] ?? $key;

            if (null !== $identity && $identity !== $candidate) {
                throw new \LogicException('The filesystem has multiple identities.');
            }

            $identity = $candidate;
        }

        return $identity ?? throw new \InvalidArgumentException('The filesystem is not registered.');
    }

    public function getCanonical(string $identity): VirtualFilesystemInterface
    {
        if (($this->getTags($identity)['identity'] ?? $identity) !== $identity) {
            throw new \InvalidArgumentException(\sprintf('"%s" is a view, not a filesystem identity.', $identity));
        }

        return $this->get($identity);
    }

    public function has(string $identifier): bool
    {
        return isset($this->tags[$identifier]);
    }

    /**
     * @return array<string, mixed>
     */
    public function getTags(string $identifier): array
    {
        if (!$this->has($identifier)) {
            throw new \InvalidArgumentException(\sprintf('A virtual filesystem with the name "%s" does not exist.', $identifier));
        }

        return $this->tags[$identifier];
    }

    /**
     * Returns all metadata for filesystems matching every criterion using strict equality.
     *
     * @param array<string, mixed> $criteria
     *
     * @return array<string, array<string, mixed>>
     */
    public function findByTags(array $criteria = []): array
    {
        return array_filter(
            $this->tags,
            static function (array $tags) use ($criteria): bool {
                foreach ($criteria as $name => $value) {
                    if (!\array_key_exists($name, $tags) || $tags[$name] !== $value) {
                        return false;
                    }
                }

                return true;
            },
        );
    }

    /**
     * Recognize directly injected services without initializing other views.
     *
     * @return \Generator<string>
     */
    private function findNames(VirtualFilesystemInterface $filesystem): \Generator
    {
        foreach ($this->tags as $key => $tags) {
            if (($this->initialized ?? $this->filesystems)->get((string) $key) === $filesystem) {
                yield (string) $key;
            }
        }
    }
}
