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
     * @var array<int|string, string>
     */
    private readonly array $namesByHash;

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
        $namesByHash = [];

        // Signed downloads must use the original view because other views of the same
        // file may serve different content. Hashing the view name keeps the URL
        // identifier stable even if the registration order changes.
        foreach (array_keys($tags) as $name) {
            $name = (string) $name;
            $hash = rtrim(strtr(base64_encode(hash('xxh3', $name, true)), '+/', '-_'), '=');
            $namesByHash[$hash] = $name;
        }

        $this->namesByHash = $namesByHash;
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
        return $this->findNames($filesystem)->current();
    }

    /**
     * Identifies the exact view in URLs without exposing its name directly. The hash
     * alone does not grant access.
     */
    public function getNameHash(VirtualFilesystemInterface $filesystem): string|null
    {
        return $this->findNames($filesystem)->key();
    }

    public function getByNameHash(string $hash): VirtualFilesystemInterface|null
    {
        return isset($this->namesByHash[$hash]) ? $this->get($this->namesByHash[$hash]) : null;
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
     * @return \Generator<string, string>
     */
    private function findNames(VirtualFilesystemInterface $filesystem): \Generator
    {
        foreach ($this->namesByHash as $hash => $name) {
            if (($this->initialized ?? $this->filesystems)->get($name) === $filesystem) {
                yield (string) $hash => $name;
            }
        }
    }
}
