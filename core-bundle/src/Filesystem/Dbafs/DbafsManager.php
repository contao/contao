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

use Contao\CoreBundle\Filesystem\Dbafs\ChangeSet\ChangeSet;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataChangeSet;
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Filesystem\FilesystemItem;
use Contao\CoreBundle\Filesystem\InvalidMetadataException;
use Contao\CoreBundle\Filesystem\MetadataValidatorInterface;
use Contao\CoreBundle\Filesystem\Reference\PathReference;
use Contao\CoreBundle\Filesystem\VirtualFilesystem;
use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;
use Contao\CoreBundle\Filesystem\VirtualFilesystemRegistry;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * This class manages access to multiple DBAFS instances. Each instance can be
 * registered with a prefix path and will be queried accordingly.
 *
 * Note: In general, user code should not directly interface with the
 *       DbafsManager, but use the VirtualFilesystem instead.
 *
 * @see VirtualFilesystem
 *
 * @experimental
 */
class DbafsManager
{
    /**
     * @var array<array-key, array{dbafs: DbafsInterface, filesystem: VirtualFilesystemInterface}>
     */
    private array $dbafs = [];

    public function __construct(
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly VirtualFilesystemRegistry $filesystems,
        private readonly MetadataValidatorInterface $metadataValidator,
    ) {
    }

    public function register(DbafsInterface $dbafs, string $pathPrefix, VirtualFilesystemInterface $filesystem): void
    {
        if (isset($this->dbafs[$pathPrefix])) {
            throw new \LogicException(\sprintf('A DBAFS is already registered at "%s".', $pathPrefix));
        }

        $this->dbafs[$pathPrefix] = ['dbafs' => $dbafs, 'filesystem' => $filesystem];

        krsort($this->dbafs, SORT_NATURAL);

        if (\count($this->dbafs) > 1) {
            $this->validateTransitiveProperties();
        }
    }

    /**
     * Returns true if a DBAFS is registered that can serve this path.
     */
    public function match(string $path): bool
    {
        return null !== $this->getDbafsForPath($path)->current();
    }

    /**
     * Returns true if a resource exists under this path.
     */
    public function has(string $path): bool
    {
        return null !== $this->getRecord($path);
    }

    /**
     * Returns true if a file exists under this path.
     */
    public function fileExists(string $path): bool
    {
        return ($record = $this->getRecord($path)) && $record->isFile();
    }

    /**
     * Returns true if a directory exists under this path.
     */
    public function directoryExists(string $path): bool
    {
        return ($record = $this->getRecord($path)) && !$record->isFile();
    }

    /**
     * Resolves a UUID to a path relative to the requested root. An ancestor DBAFS can
     * own the UUID as long as the resource itself lies inside that root.
     *
     *     resolveUuid($uuid); // returns "files/foo/bar"
     *     resolveUuid($uuid, 'files/foo'); // returns "bar"
     *
     * @throws UnableToResolveUuidException
     */
    public function resolveUuid(Uuid $uuid, string $prefix = ''): string
    {
        [, $path] = $this->locateUuid($uuid, $prefix);

        return Path::makeRelative($path, $prefix);
    }

    /**
     * @internal
     */
    public function getFilesystem(Uuid $uuid): VirtualFilesystemInterface
    {
        [$prefix] = $this->locateUuid($uuid, '');

        return $this->dbafs[$prefix]['filesystem'];
    }

    /**
     * Returns the last modified time or null if no DBAFS exists for the given $path
     * that supports the attribute and contains a matching record.
     */
    public function getLastModified(string $path): int|null
    {
        $dbafsIterator = $this->getDbafsForPath($path);

        if (
            ($dbafs = $dbafsIterator->current())
            && $dbafs->getSupportedFeatures() & DbafsInterface::FEATURE_LAST_MODIFIED
            && ($record = $dbafs->getRecord(Path::makeRelative($path, $dbafsIterator->key())))
        ) {
            return $record->getLastModified();
        }

        return null;
    }

    /**
     * Returns the file size or null if no DBAFS exists for the given $path that
     * supports the attribute and contains a matching record.
     */
    public function getFileSize(string $path): int|null
    {
        $dbafsIterator = $this->getDbafsForPath($path);

        if (
            ($dbafs = $dbafsIterator->current())
            && $dbafs->getSupportedFeatures() & DbafsInterface::FEATURE_FILE_SIZE
            && ($record = $dbafs->getRecord(Path::makeRelative($path, $dbafsIterator->key())))
        ) {
            return $record->getFileSize();
        }

        return null;
    }

    /**
     * Returns the mime type or null if no DBAFS exists for the given $path that
     * supports the attribute and contains a matching record.
     */
    public function getMimeType(string $path): string|null
    {
        $dbafsIterator = $this->getDbafsForPath($path);

        if (
            ($dbafs = $dbafsIterator->current())
            && $dbafs->getSupportedFeatures() & DbafsInterface::FEATURE_MIME_TYPE
            && ($record = $dbafs->getRecord(Path::makeRelative($path, $dbafsIterator->key())))
        ) {
            return $record->getMimeType();
        }

        return null;
    }

    /**
     * Prefer the broadest store rooted within the view, so moving a file out of a
     * nested store can preserve its UUID.
     */
    public function getUuid(string $path, string $prefix = ''): Uuid|null
    {
        foreach (array_reverse(iterator_to_array($this->getCandidatesForPrefix($prefix)), true) as $dbafsPrefix => $dbafs) {
            if (!Path::isBasePath("/$dbafsPrefix", "/$path")) {
                continue;
            }

            if ($uuid = $dbafs->getRecord(Path::makeRelative($path, (string) $dbafsPrefix))?->getUuid()) {
                return $uuid;
            }
        }

        return null;
    }

    /**
     * Returns merged extra metadata from all DBAFS that are able to serve the given $path.
     */
    public function getExtraMetadata(string $path): ExtraMetadata
    {
        $values = [];

        foreach ($this->getMetadataRecords($path) as $record) {
            $values = [...$record['values'], ...$values];
        }

        return new ExtraMetadata($values);
    }

    /**
     * Replaces mapped metadata in each DBAFS with a record for the given path. Each
     * DBAFS receives the fields it declares or already stores, plus any unclaimed
     * fields for legacy listeners.
     *
     * Once all changes have been computed, the callback runs for each non-empty
     * change set before validation starts. A callback exception or validation failure
     * prevents all writes. Each DBAFS persists its own changes, so earlier writes may
     * remain if a later write fails.
     *
     * @param (\Closure(MetadataChangeSet): void)|null $beforeApply
     *
     * @throws InvalidMetadataException
     */
    public function setExtraMetadata(string $path, ExtraMetadata $metadata, \Closure|null $beforeApply = null): void
    {
        $records = $this->getMetadataRecords($path);

        if (!$records) {
            throw new \InvalidArgumentException(\sprintf('No resource exists for the given path "%s".', $path));
        }

        // TODO: Stop forwarding unclaimed fields to legacy listeners in Contao 7.
        $unclaimed = $metadata->all();

        foreach ($records as $record) {
            $unclaimed = array_diff_key($unclaimed, $record['fields']);
        }

        $updates = [];

        foreach ($records as $record) {
            $values = array_intersect_key($metadata->all(), [...$record['fields'], ...$unclaimed]);
            $recordMetadata = new ExtraMetadata($values, $metadata->defaultLocales);
            $changeSet = $record['dbafs']->computeExtraMetadataChangeSet($record['path'], $recordMetadata);

            if ($changeSet->changes) {
                $updates[] = [$record, $changeSet];
            }
        }

        if (!$updates) {
            return;
        }

        if ($beforeApply) {
            foreach ($updates as [, $changeSet]) {
                $beforeApply($changeSet);
            }
        }

        $violations = new ConstraintViolationList();

        foreach ($updates as [$record, $changeSet]) {
            $reference = new PathReference($this->filesystems->getIdentity($record['filesystem']), $record['path']);
            $violations->addAll($this->metadataValidator->validate($reference, $changeSet));
        }

        if (\count($violations)) {
            throw new InvalidMetadataException($metadata, $violations);
        }

        foreach ($updates as [$record, $changeSet]) {
            $record['dbafs']->applyExtraMetadataChangeSet($record['path'], $changeSet);
        }

        $changeSet = new ChangeSet([], [$path => []], []);
        $this->dispatchFilesystemChanges($changeSet);
    }

    /**
     * Resolve ownership before the first write, including fields without a value yet.
     *
     * @return list<array{dbafs: DbafsInterface, filesystem: VirtualFilesystemInterface, path: string, values: array<string, mixed>, fields: array<string, mixed>}>
     */
    private function getMetadataRecords(string $path): array
    {
        $records = [];
        $claimed = [];

        foreach ($this->getDbafsForPath($path) as $prefix => $dbafs) {
            $relativePath = Path::makeRelative($path, $prefix);

            if (!$record = $dbafs->getRecord($relativePath)) {
                continue;
            }

            $values = $record->getExtraMetadata()->all();
            $fields = $dbafs->getMetadataFields() + $values;

            if ($duplicates = array_intersect_key($claimed, $fields)) {
                throw new \LogicException(\sprintf('The metadata key(s) "%s" appeared in more than one matching DBAFS for path "%s".', implode('", "', array_keys($duplicates)), $path));
            }

            $claimed = [...$claimed, ...$fields];

            $records[] = [
                ...$this->dbafs[$prefix],
                'path' => $relativePath,
                'values' => $values,
                'fields' => $fields,
            ];
        }

        return $records;
    }

    /**
     * List contents from all DBAFS that are able to serve the given $path.
     *
     * Each path is guaranteed to be only reported once, i.e. identical paths from
     * DBAFs with a lower specificity will be ignored.
     *
     * @return \Generator<FilesystemItem>
     */
    public function listContents(string $path, bool $deep = false): \Generator
    {
        $covered = [];

        foreach ($this->getDbafsForPath($path) as $prefix => $dbafs) {
            foreach ($dbafs->getRecords(Path::makeRelative($path, $prefix), $deep) as $item) {
                $itemPath = Path::join($prefix, $item->getPath());

                if (\in_array($itemPath, $covered, true)) {
                    continue;
                }

                $covered[] = $itemPath;

                yield $item->withPath($itemPath);
            }
        }
    }

    /**
     * Syncs all DBAFS that match all or parts of the given $paths.
     */
    public function sync(string ...$paths): ChangeSet
    {
        $dbafsAndPathsByPrefix = [];

        // Sync all DBAFS if no paths are supplied, otherwise individually match paths
        // according to the configured DBAFS prefixes
        if (!$paths) {
            foreach ($this->dbafs as $prefix => ['dbafs' => $dbafs]) {
                $dbafsAndPathsByPrefix[$prefix] = [$dbafs, []];
            }
        } else {
            foreach ($paths as $path) {
                foreach ($this->getDbafsForPath(rtrim($path, '*')) as $prefix => $dbafs) {
                    $entry = $dbafsAndPathsByPrefix[$prefix] ?? [$dbafs, []];
                    $entry[1][] = Path::makeRelative($path, $prefix);

                    $dbafsAndPathsByPrefix[$prefix] = $entry;
                }
            }
        }

        // Ensure a consistent order
        ksort($dbafsAndPathsByPrefix, SORT_NATURAL);

        $changeSet = ChangeSet::createEmpty();

        foreach ($dbafsAndPathsByPrefix as $prefix => [$dbafs, $matchingPaths]) {
            $changeSet = $changeSet->withOther($dbafs->sync(...$matchingPaths), (string) $prefix);
        }

        $this->dispatchFilesystemChanges($changeSet);

        return $changeSet;
    }

    private function dispatchFilesystemChanges(ChangeSet $changeSet): void
    {
        if ($changeSet->isEmpty()) {
            return;
        }

        $itemsToCreate = $changeSet->getItemsToCreate();
        $itemsToUpdate = $changeSet->getItemsToUpdate();
        $itemsToDelete = $changeSet->getItemsToDelete();

        // Dispatch an individual DbafsChangeEvent for each affected VFS storage
        foreach ($this->filesystems->findByTags() as $name => $tags) {
            if (!\is_string($prefix = $tags['prefix'] ?? null)) {
                continue;
            }

            $toStorageRelativePath = static function (string $rootRelativePath) use ($prefix): string|null {
                if ('' === $prefix) {
                    return $rootRelativePath;
                }

                return Path::isBasePath($prefix, $rootRelativePath) ? Path::makeRelative($rootRelativePath, $prefix) : null;
            };

            $created = $updated = $deleted = [];

            foreach ($itemsToCreate as $item) {
                if (null !== ($path = $toStorageRelativePath($item->getPath()))) {
                    $created[] = $path;
                }
            }

            foreach ($itemsToDelete as $item) {
                if (null !== ($path = $toStorageRelativePath($item->getPath()))) {
                    $deleted[] = $path;
                }
            }

            foreach ($itemsToUpdate as $item) {
                $path = $toStorageRelativePath($item->getExistingPath());

                if (!$item->updatesPath()) {
                    if (null !== $path) {
                        $updated[] = ['path' => $path];
                    }

                    continue;
                }

                $newPath = $toStorageRelativePath($item->getNewPath());

                // A null path is outside this storage. Moves across its boundary appear as
                // creations at the destination and deletions at the source.
                if (null !== $path && null !== $newPath) {
                    $updated[] = ['path' => $path, 'newPath' => $newPath];
                } elseif (null !== $newPath) {
                    $created[] = $newPath;
                } elseif (null !== $path) {
                    $deleted[] = $path;
                }
            }

            if ($created || $updated || $deleted) {
                $event = new DbafsChangeEvent($created, $updated, $deleted);
                $this->eventDispatcher->dispatch($event, 'contao.dbafs.changed.'.$name);
            }
        }
    }

    private function getRecord(string $path): FilesystemItem|null
    {
        $dbafsIterator = $this->getDbafsForPath($path);

        if (!$dbafs = $dbafsIterator->current()) {
            return null;
        }

        return $dbafs->getRecord(Path::makeRelative($path, $dbafsIterator->key()));
    }

    /**
     * @return array{string, string} The owning DBAFS prefix and root-relative path
     */
    private function locateUuid(Uuid $uuid, string $prefix): array
    {
        $match = null;

        foreach ($this->dbafs as $dbafsPrefix => ['dbafs' => $dbafs]) {
            if (!Path::isBasePath("/$prefix", "/$dbafsPrefix") && !Path::isBasePath("/$dbafsPrefix", "/$prefix")) {
                continue;
            }

            if (null === ($path = $dbafs->getPathFromUuid($uuid))) {
                continue;
            }

            $path = Path::join((string) $dbafsPrefix, $path);

            if (!Path::isBasePath("/$prefix", "/$path") || !Path::isBasePath("/$dbafsPrefix", "/$path")) {
                continue;
            }

            if (null !== $match) {
                throw new \LogicException(\sprintf('The UUID "%s" belongs to multiple DBAFS instances.', $uuid));
            }

            $match = [(string) $dbafsPrefix, $path];
        }

        return $match ?? throw new UnableToResolveUuidException($uuid);
    }

    /**
     * @return \Generator<string, DbafsInterface>
     */
    private function getCandidatesForPrefix(string $prefix): \Generator
    {
        foreach ($this->dbafs as $dbafsPrefix => ['dbafs' => $dbafs]) {
            if (Path::isBasePath("/$prefix", "/$dbafsPrefix")) {
                yield (string) $dbafsPrefix => $dbafs;
            }
        }
    }

    /**
     * @return \Generator<string, DbafsInterface>
     */
    private function getDbafsForPath(string $path): \Generator
    {
        foreach ($this->dbafs as $dbafsPrefix => ['dbafs' => $dbafs]) {
            if (Path::isBasePath("/$dbafsPrefix", "/$path")) {
                yield (string) $dbafsPrefix => $dbafs;
            }
        }
    }

    /**
     * Ensures that all DBAFS with a more specific prefix are also supporting
     * everything each less specific one does.
     *
     * For example, a DBAFS with prefix "files/media" must also support "fileSize" if
     * the DBAFS under "files" does. It could, however, support additional properties
     * like "mimeType" even if the "files" DBAFS does not.
     */
    private function validateTransitiveProperties(): void
    {
        $currentPrefix = '';
        $supportedFeatures = DbafsInterface::FEATURES_NONE;

        foreach (array_reverse($this->dbafs, true) as $prefix => ['dbafs' => $dbafs]) {
            if (Path::isBasePath("/$currentPrefix", "/$prefix")) {
                // Find all feature flags that are required but not supported
                $nonTransitive = $supportedFeatures & ~$dbafs->getSupportedFeatures();

                if (0 !== $nonTransitive) {
                    $features = implode('" and "', $this->getFeatureFlagsAsNames($nonTransitive));

                    throw new \LogicException(\sprintf('The transitive feature(s) "%s" must be supported for any DBAFS with a path prefix "%s", because they are also supported for "%s".', $features, $prefix, $currentPrefix));
                }
            }

            $currentPrefix = $prefix;
            $supportedFeatures = $dbafs->getSupportedFeatures();
        }
    }

    /**
     * @return array<string>
     */
    private function getFeatureFlagsAsNames(int $flags): array
    {
        $reflection = new \ReflectionClass(DbafsInterface::class);
        $resolved = [];

        foreach ($reflection->getReflectionConstants() as $constant) {
            if (($constant->getValue() & $flags) && str_starts_with($name = $constant->getName(), 'FEATURE_')) {
                $resolved[] = strtolower(str_replace('_', ' ', substr($name, 8)));
            }
        }

        return $resolved;
    }
}
