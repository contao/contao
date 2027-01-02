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

use Contao\CoreBundle\File\LocalizedValue;
use Contao\CoreBundle\Filesystem\Dbafs\ChangeSet\ChangeSet;
use Contao\CoreBundle\Filesystem\Dbafs\Hashing\Context;
use Contao\CoreBundle\Filesystem\Dbafs\Hashing\HashGeneratorInterface;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\Localized;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\LocalizedMetadataMapper;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataChangeSet;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataField;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataMapperInterface;
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Filesystem\FilesystemItem;
use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;
use Contao\CoreBundle\Tests\Filesystem\Dbafs\DbafsTest;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Column;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Service\ResetInterface;

/**
 * @phpstan-type DatabasePaths array<string|int, self::RESOURCE_FILE|self::RESOURCE_DIRECTORY>
 * @phpstan-type FilesystemPaths \Generator<string, self::RESOURCE_*>
 * @phpstan-type Record array{isFile: bool, path: string, lastModified: ?int, fileSize: ?int, mimeType: ?string, extra: ExtraMetadata, legacyFields: array<string, MetadataField>}
 *
 * @phpstan-import-type CreateItemDefinition from ChangeSet
 * @phpstan-import-type UpdateItemDefinition from ChangeSet
 * @phpstan-import-type DeleteItemDefinition from ChangeSet
 *
 * @experimental
 */
class Dbafs implements DbafsInterface, ResetInterface
{
    final public const FILE_MARKER_EXCLUDED = '.nosync';

    final public const FILE_MARKER_PUBLIC = '.public';

    private const RESOURCE_FILE = ChangeSet::TYPE_FILE;

    private const RESOURCE_DIRECTORY = ChangeSet::TYPE_DIRECTORY;

    private const RESOURCE_DOES_NOT_EXIST = -1;

    private const PATH_SUFFIX_SHALLOW_DIRECTORY = '//';

    private const array RESERVED_COLUMNS = ['id', 'pid', 'uuid', 'path', 'hash', 'lastmodified', 'type'];

    private const array LEGACY_TL_FILES_COLUMNS = ['extension', 'found', 'name', 'tstamp'];

    private string $dbPathPrefix = '';

    private int $bulkInsertSize = 100;

    private bool $useLastModified = true;

    /**
     * @var array<string|int, array|null>
     *
     * @phpstan-var array<string|int, Record|null>
     */
    private array $records = [];

    /**
     * @var array<string, string|null>
     */
    private array $pathByUuid = [];

    /**
     * @var array<int, string|null>
     */
    private array $pathById = [];

    /**
     * @var array<string, MetadataField>|null
     */
    private array|null $metadataFields = null;

    /**
     * @var array<string, true>
     */
    private array $mappedColumns = [];

    /**
     * @var list<array{mapper: MetadataMapperInterface, fields: array<string, MetadataField>, columns: array<string, int>}>
     */
    private array $metadataMappers = [];

    /**
     * @internal Use the "contao.filesystem.dbafs_factory" service to create new instances.
     */
    public function __construct(
        private readonly HashGeneratorInterface $hashGenerator,
        private readonly Connection $connection,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly VirtualFilesystemInterface $filesystem,
        private readonly string $table,
    ) {
    }

    public function addMetadataMapper(MetadataMapperInterface $mapper): void
    {
        if (null !== $this->metadataFields) {
            throw new \LogicException('Cannot register a metadata mapper after the metadata fields have been resolved.');
        }

        $columns = $mapper->getColumns();
        $mappedColumns = $this->mappedColumns;

        foreach ($columns as $column) {
            if ($this->isReservedColumn($column)) {
                throw new \LogicException(\sprintf('The metadata column "%s" is a reserved name.', $column));
            }

            $key = strtolower($column);

            if (isset($mappedColumns[$key])) {
                throw new \LogicException(\sprintf('The metadata column "%s" is already mapped.', $column));
            }

            $mappedColumns[$key] = true;
        }

        $this->mappedColumns = $mappedColumns;
        $this->metadataMappers[] = ['mapper' => $mapper, 'fields' => [], 'columns' => array_flip($columns)];
    }

    public function getMetadataFields(): array
    {
        if (null !== $this->metadataFields) {
            return $this->metadataFields;
        }

        // Resolving DCA fields can initialize the Contao framework. Defer this until
        // metadata is needed so the filesystem can be constructed safely.
        $fields = [];

        foreach ($this->metadataMappers as $index => $mapping) {
            $this->metadataMappers[$index]['fields'] = [];

            foreach ($mapping['mapper']->getFields() as $field) {
                if (isset($fields[$field->name])) {
                    throw new \LogicException(\sprintf('The metadata field "%s" is already mapped.', $field->name));
                }

                $fields[$field->name] = $field;
                $this->metadataMappers[$index]['fields'][$field->name] = $field;
            }
        }

        return $this->metadataFields = $fields;
    }

    public function setDatabasePathPrefix(string $prefix): void
    {
        $this->dbPathPrefix = Path::canonicalize($prefix);
    }

    public function setBulkInsertSize(int $chunkSize): void
    {
        $this->bulkInsertSize = $chunkSize;
    }

    public function useLastModified(bool $enable = true): void
    {
        $this->useLastModified = $enable;
    }

    public function getPathFromUuid(Uuid $uuid): string|null
    {
        $uuidBytes = $uuid->toBinary();

        if (!\array_key_exists($uuidBytes, $this->pathByUuid)) {
            $this->loadRecordByUuid($uuidBytes);
        }

        return $this->pathByUuid[$uuidBytes];
    }

    public function getPathFromId(int $id): string|null
    {
        if (!\array_key_exists($id, $this->pathById)) {
            $this->loadRecordById($id);
        }

        return $this->pathById[$id];
    }

    public function getRecord(string $path): FilesystemItem|null
    {
        if (!\array_key_exists($path, $this->records)) {
            $this->loadRecordByPath($path);
        }

        if (null !== ($record = $this->records[$path])) {
            return $this->toFilesystemItem($record);
        }

        return null;
    }

    /**
     * @return \Generator<FilesystemItem>
     */
    public function getRecords(string $path, bool $deep = false): \Generator
    {
        $path = Path::join($this->dbPathPrefix, $path);
        $table = $this->connection->quoteSingleIdentifier($this->table);

        $searchLiteral = '' !== $path ? "$path/%" : '%';

        if ($deep) {
            $rows = $this->connection->fetchAllAssociative(
                "SELECT * FROM $table WHERE path LIKE ? ORDER BY path",
                [$searchLiteral],
            );
        } else {
            $rows = $this->connection->fetchAllAssociative(
                "SELECT * FROM $table WHERE path LIKE ? AND path NOT LIKE ? ORDER BY path",
                [$searchLiteral, "$searchLiteral/%"],
            );
        }

        foreach ($rows as $row) {
            $itemPath = $this->convertToFilesystemPath($row['path']);

            if (!\array_key_exists($itemPath, $this->records)) {
                $this->populateRecord($row);
            }

            yield $this->toFilesystemItem($this->records[$itemPath]);
        }
    }

    public function computeExtraMetadataChangeSet(string $path, ExtraMetadata $metadata): MetadataChangeSet
    {
        if (!$record = $this->getRecord($path)) {
            throw new \InvalidArgumentException(\sprintf('Record for path "%s" does not exist.', $path));
        }

        $fields = $this->getMetadataFields() + $this->records[$path]['legacyFields'];

        foreach (array_intersect_key($metadata->all(), $fields) as $name => $value) {
            if ($fields[$name]->type instanceof Localized && !$value instanceof LocalizedValue) {
                throw new \InvalidArgumentException(\sprintf('The metadata field "%s" requires a LocalizedValue.', $name));
            }

            if (!$fields[$name]->type instanceof Localized && $value instanceof LocalizedValue) {
                throw new \InvalidArgumentException(\sprintf('The metadata field "%s" is not localized.', $name));
            }
        }

        return new MetadataChangeSet($record->getExtraMetadata(), $metadata, $fields);
    }

    public function applyExtraMetadataChangeSet(string $path, MetadataChangeSet $changeSet): void
    {
        if (!$uuid = $this->getRecord($path)?->getUuid()?->toBinary()) {
            throw new \InvalidArgumentException(\sprintf('Record for path "%s" does not exist.', $path));
        }

        $legacyFields = $this->records[$path]['legacyFields'];
        $changed = array_flip(array_column($changeSet->changes, 'field'));
        $data = [];

        foreach ($this->metadataMappers as $mapping) {
            $fields = $mapping['fields'];

            if ($mapping['mapper'] instanceof LocalizedMetadataMapper) {
                $fields = [...$fields, ...$legacyFields];
            }

            if (!array_intersect_key($fields, $changed)) {
                continue;
            }

            $values = array_intersect_key($changeSet->after->all(), $fields);
            $columns = $mapping['mapper']->toDatabase(new ExtraMetadata($values));

            if ($unknown = array_diff_key($columns, $mapping['columns'])) {
                throw new \LogicException(\sprintf('Undeclared metadata column "%s".', array_key_first($unknown)));
            }

            $data = [...$data, ...$columns];
        }

        // TODO: Remove in Contao 7
        if ($this->eventDispatcher->hasListeners(StoreDbafsMetadataEvent::class)) {
            trigger_deprecation('contao/core-bundle', '6.1', 'Listening to the "%s" event is deprecated and will no longer work in Contao 7. Use "%s::toDatabase()" instead.', StoreDbafsMetadataEvent::class, MetadataMapperInterface::class);

            $data += $this->getLegacyMetadataUpdates($path, $uuid, $changeSet->after);
        }

        if ($data) {
            $this->connection->update($this->table, $data, ['uuid' => $uuid]);

            // Reload the values after storage conversions.
            unset($this->records[$path]);
        }
    }

    /**
     * Clear cached records and resolved metadata fields.
     */
    public function reset(): void
    {
        $this->metadataFields = null;
        $this->records = [];
        $this->pathByUuid = [];
        $this->pathById = [];
    }

    public function sync(string ...$paths): ChangeSet
    {
        [$searchPaths, $parentPaths] = $this->getNormalizedSearchPaths(...$paths);

        // Gather all information from the database and filesystem
        [$dbPaths, $allDbHashesByPath, $allLastModifiedByPath, $allUuidsByPath] = $this->getDatabaseEntries($searchPaths, $parentPaths);
        $filesystemIterator = $this->getFilesystemPaths($searchPaths, $parentPaths);

        $changeSet = $this->doComputeChangeSet($dbPaths, $allDbHashesByPath, $allLastModifiedByPath, $filesystemIterator, $searchPaths);
        $this->applyChangeSet($changeSet, $this->getUuidsByPathAfterMoves($changeSet, $allUuidsByPath));

        // Update previously cached items
        foreach ($changeSet->getItemsToCreate() as $itemToCreate) {
            if (\array_key_exists($path = $itemToCreate->getPath(), $this->records)) {
                unset($this->records[$path]);
            }
        }

        foreach ($changeSet->getItemsToUpdate() as $itemToUpdate) {
            $path = $itemToUpdate->getExistingPath();

            if (null === ($record = $this->records[$path] ?? null) || !$itemToUpdate->updatesPath()) {
                continue;
            }

            $record['path'] = $itemToUpdate->getNewPath();
            unset($this->records[$path]);

            $this->records[$itemToUpdate->getNewPath()] = $record;

            $this->pathById[array_search($path, $this->pathById, true)] = $itemToUpdate->getNewPath();
            $this->pathByUuid[array_search($path, $this->pathByUuid, true)] = $itemToUpdate->getNewPath();
        }

        foreach ($changeSet->getItemsToDelete() as $itemToDelete) {
            unset($this->records[$itemToDelete->getPath()]);

            $this->pathById = array_diff($this->pathById, [$itemToDelete->getPath()]);
            $this->pathByUuid = array_diff($this->pathByUuid, [$itemToDelete->getPath()]);
        }

        return $changeSet;
    }

    /**
     * Computes the current change set. @See DbafsInterface::sync() for more details
     * on the $paths parameter.
     */
    public function computeChangeSet(string ...$paths): ChangeSet
    {
        [$searchPaths, $parentPaths] = $this->getNormalizedSearchPaths(...$paths);

        // Gather all information from the database and filesystem
        [$dbPaths, $allDbHashesByPath, $allLastModifiedByPath] = $this->getDatabaseEntries($searchPaths, $parentPaths);
        $filesystemIterator = $this->getFilesystemPaths($searchPaths, $parentPaths);

        return $this->doComputeChangeSet($dbPaths, $allDbHashesByPath, $allLastModifiedByPath, $filesystemIterator, $searchPaths);
    }

    public function getSupportedFeatures(): int
    {
        return $this->useLastModified ? DbafsInterface::FEATURE_LAST_MODIFIED : DbafsInterface::FEATURES_NONE;
    }

    /**
     * @phpstan-param Record $record
     */
    private function toFilesystemItem(array $record): FilesystemItem
    {
        $uuid = array_search($record['path'], $this->pathByUuid, true);

        return new FilesystemItem(
            $record['isFile'],
            $record['path'],
            isset($record['lastModified']) ? (int) $record['lastModified'] : null,
            isset($record['fileSize']) ? (int) $record['fileSize'] : null,
            $record['mimeType'],
            $record['extra'],
            Uuid::fromBinary($uuid),
        );
    }

    /**
     * @param array<string|int, int>      $dbPaths
     * @param array<string|int, string>   $allDbHashesByPath
     * @param array<string|int, int|null> $allLastModifiedByPath
     * @param \Generator<string, int>     $filesystemIterator
     * @param array<string>               $searchPaths
     *
     * @phpstan-param DatabasePaths   $dbPaths
     * @phpstan-param FilesystemPaths $filesystemIterator
     */
    private function doComputeChangeSet(array $dbPaths, array $allDbHashesByPath, array $allLastModifiedByPath, \Generator $filesystemIterator, array $searchPaths): ChangeSet
    {
        // We're identifying items by their (old) path and store any detected changes as
        // an array of definitions
        $itemsToCreate = [];
        $itemsToUpdate = [];

        // To detect orphans, we start with a list of all items and remove them once found
        $itemsToDelete = $dbPaths;

        // We keep a list of hashes and names of traversed child elements indexed by
        // their directory path so that we are later able to compute the directory hash
        $dirHashesParts = [];
        $lastModifiedUpdates = [];

        $isPartialSync = \count($dbPaths) !== \count($allDbHashesByPath);

        foreach ($filesystemIterator as $path => $type) {
            $name = basename($path);
            $parentDir = \dirname($path);
            $oldHash = $allDbHashesByPath[$path] ?? null;

            if (self::RESOURCE_FILE === $type) {
                $oldLastModified = $allLastModifiedByPath[$path] ?? null;

                // Allow falling back (= skip hashing) to the existing hash if useLastModified is
                // enabled, and we already got an existing timestamp
                $fallback = $this->useLastModified && null !== $oldLastModified && $oldHash ? $oldHash : null;

                $hashContext = new Context($fallback, $oldLastModified);
                $this->hashGenerator->hashFileContent($this->filesystem, $path, $hashContext);

                if ($this->useLastModified && $hashContext->lastModifiedChanged()) {
                    $lastModifiedUpdates[$path] = $hashContext->getLastModified();
                }

                $hash = $hashContext->getResult();
            } elseif (self::RESOURCE_DIRECTORY === $type) {
                $childHashes = $dirHashesParts[$path] ?? [];

                // In partial sync we need to manually add child hashes of items that we do not
                // traverse but which still contribute to the directory hash
                if ($isPartialSync && !$this->inPath($path, $searchPaths, false)) {
                    $directChildrenPattern = \sprintf('@^%s/[^/]+[/]?$@', preg_quote($path, '@'));

                    foreach ($allDbHashesByPath as $childPath => $childHash) {
                        $childName = basename((string) $childPath);

                        if (\array_key_exists($childName, $childHashes) || 1 !== preg_match($directChildrenPattern, (string) $childPath)) {
                            continue;
                        }

                        $childHashes[$childName] = $childHash.$childName;
                    }
                }

                // Compute directory hash
                $childHashes = array_filter($childHashes);
                ksort($childHashes, SORT_STRING);

                $hash = $this->hashGenerator->hashString(implode("\0", $childHashes));

                unset($dirHashesParts[$path]);
            } else {
                // Remember hash and name; skip non-existent resources,
                $dirHashesParts[$parentDir][$name] = null;

                continue;
            }

            $dirHashesParts[$parentDir][$name] = $hash.$name;

            // Detect changes
            if (null === $oldHash) {
                // Resource was not found; create a new record (we're detecting moves further down)
                $itemsToCreate[$path] = [ChangeSet::ATTR_HASH => $hash, ChangeSet::ATTR_PATH => $path, ChangeSet::ATTR_TYPE => $type];
            } elseif ($hash !== $oldHash) {
                if ($dbPaths[$path] !== $type) {
                    // Type has changed; create a new record and delete the current one
                    $itemsToCreate[$path] = [ChangeSet::ATTR_HASH => $hash, ChangeSet::ATTR_PATH => $path, ChangeSet::ATTR_TYPE => $type];

                    continue;
                }

                // Hash has changed; update the record
                $itemsToUpdate[$path] = [ChangeSet::ATTR_HASH => $hash];
            }

            unset($itemsToDelete[$path]);
        }

        // Ignore all children of shallow directories
        $shallowDirectories = array_filter(
            $searchPaths,
            static fn (string $path): bool => self::PATH_SUFFIX_SHALLOW_DIRECTORY === substr($path, -2),
        );

        if ($shallowDirectories) {
            foreach (array_keys($itemsToDelete) as $item) {
                if ($this->inPath((string) $item, $shallowDirectories)) {
                    unset($itemsToDelete[$item]);
                }
            }
        }

        // Detect moves: If items that should get created can be found in the list of
        // orphans, only update their path.
        $hasMoves = false;

        foreach ($itemsToCreate as $path => $dataToInsert) {
            $candidates = array_intersect(
                array_keys($itemsToDelete),
                array_keys($allDbHashesByPath, $dataToInsert[ChangeSet::ATTR_HASH], true),
            );

            if (\count($candidates) > 1) {
                // If two or more files with the same hash were moved, try to identify them by
                // their name.
                $candidates = array_filter(
                    $candidates,
                    static fn (string $candidatePath): bool => basename((string) $path) === basename($candidatePath),
                );
            }

            if (1 !== \count($candidates)) {
                continue;
            }

            $oldPath = reset($candidates);

            // We identified a move, transfer to update list
            $itemsToUpdate[$oldPath] = [ChangeSet::ATTR_PATH => (string) $path];
            unset($itemsToCreate[$path], $itemsToDelete[$oldPath]);

            if (null !== ($lastModified = $lastModifiedUpdates[$path] ?? null)) {
                $lastModifiedUpdates[$oldPath] = $lastModified;
                unset($lastModifiedUpdates[$path]);
            }

            $hasMoves = true;
        }

        if ($hasMoves) {
            ksort($itemsToUpdate, SORT_NATURAL);
        } else {
            $itemsToUpdate = array_reverse($itemsToUpdate, true);
        }

        return new ChangeSet(
            array_reverse(array_values($itemsToCreate)),
            $itemsToUpdate,
            $itemsToDelete,
            $lastModifiedUpdates,
        );
    }

    private function loadRecordByUuid(string $uuid): void
    {
        $row = $this->connection->fetchAssociative(
            \sprintf('SELECT * FROM %s WHERE uuid = ?', $this->connection->quoteSingleIdentifier($this->table)),
            [$uuid],
        );

        if (false === $row) {
            $this->pathByUuid[$uuid] = null;

            return;
        }

        $this->populateRecord($row);
    }

    private function loadRecordById(int $id): void
    {
        $row = $this->connection->fetchAssociative(
            \sprintf('SELECT * FROM %s WHERE id = ?', $this->connection->quoteSingleIdentifier($this->table)),
            [$id],
        );

        if (false === $row) {
            $this->pathById[$id] = null;

            return;
        }

        $this->populateRecord($row);
    }

    private function loadRecordByPath(string $path): void
    {
        $row = $this->connection->fetchAssociative(
            \sprintf('SELECT * FROM %s WHERE path = ?', $this->connection->quoteSingleIdentifier($this->table)),
            [$this->convertToDatabasePath($path)],
        );

        if (false === $row) {
            $this->records[$path] = null;

            return;
        }

        $this->populateRecord($row);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function populateRecord(array $row): void
    {
        $path = $this->convertToFilesystemPath($row['path']);
        $isFile = 'file' === $row['type'];

        $declared = $this->getMetadataFields();
        $values = [];
        $legacyFields = [];

        foreach ($this->metadataMappers as $mapping) {
            $fields = $mapping['mapper']->fromDatabase(array_intersect_key($row, $mapping['columns']))->all();

            if ($unknown = array_diff_key($fields, $mapping['fields'])) {
                // Older tl_files.meta entries may outlive their DCA definition.
                if (!$mapping['mapper'] instanceof LocalizedMetadataMapper || array_intersect_key($unknown, $declared)) {
                    throw new \LogicException(\sprintf('Undeclared metadata field "%s".', array_key_first($unknown)));
                }

                foreach (array_keys($unknown) as $name) {
                    $legacyFields[$name] = new MetadataField($name, Localized::of('string'));
                }
            }

            $values = [...$values, ...$fields];
        }

        $metadata = new ExtraMetadata($values);

        // TODO: Remove in Contao 7
        if ($this->eventDispatcher->hasListeners(RetrieveDbafsMetadataEvent::class)) {
            trigger_deprecation('contao/core-bundle', '6.1', 'Listening to the "%s" event is deprecated and will no longer work in Contao 7. Use "%s::fromDatabase()" instead.', RetrieveDbafsMetadataEvent::class, MetadataMapperInterface::class);

            $event = new RetrieveDbafsMetadataEvent($this->table, $row, $metadata);
            $this->eventDispatcher->dispatch($event);
            $metadata = $event->getExtraMetadata();
        }

        /** @phpstan-var Record $record */
        $record = [
            'isFile' => $isFile,
            'path' => $path,
            'lastModified' => null,
            'fileSize' => null,
            'mimeType' => null,
            'extra' => $metadata,
            'legacyFields' => $legacyFields,
        ];

        if ($this->useLastModified) {
            $record['lastModified'] = $row['lastModified'];
        }

        $this->records[$path] = $record;
        $this->pathByUuid[$row['uuid']] = $path;
        $this->pathById[$row['id']] = $path;
    }

    /**
     * @param array<string|int, string> $uuidsByPath
     *
     * @return array<string|int, string>
     */
    private function getUuidsByPathAfterMoves(ChangeSet $changeSet, array $uuidsByPath): array
    {
        $updatedUuidsByPath = $uuidsByPath;

        // Child entries need the parent's UUID at its new path before any writes
        foreach ($changeSet->getItemsToUpdate() as $itemToUpdate) {
            if ($itemToUpdate->updatesPath()) {
                $updatedUuidsByPath[$itemToUpdate->getNewPath()] = $uuidsByPath[$itemToUpdate->getExistingPath()];
            }
        }

        return $updatedUuidsByPath;
    }

    /**
     * Updates the database from a given change set. We're using chunked inserts for
     * better performance.
     *
     * @param array<string|int, string> $allUuidsByPath
     */
    private function applyChangeSet(ChangeSet $changeSet, array $allUuidsByPath): void
    {
        if ($changeSet->isEmpty($this->useLastModified)) {
            return;
        }

        $getParentUuid = static function (string $path) use (&$allUuidsByPath): string|null {
            if ('.' === ($parentPath = \dirname($path))) {
                return null;
            }

            return $allUuidsByPath[$parentPath] ?? null;
        };

        $allLastModifiedUpdatesByPath = [];

        foreach ($changeSet->getItemsToUpdate(true) as $itemToUpdate) {
            if ($itemToUpdate->updatesLastModified()) {
                $allLastModifiedUpdatesByPath[$itemToUpdate->getExistingPath()] = $itemToUpdate->getLastModified();
            }
        }

        $this->connection->beginTransaction();

        // Inserts
        $currentTime = time();
        $inserts = [];

        foreach ($changeSet->getItemsToCreate() as $itemToCreate) {
            $newUuid = Uuid::v1()->toBinary();

            if ($itemToCreate->isDirectory()) {
                // Add new UUID to lookup so that child entries will be able to reference it
                $allUuidsByPath[$itemToCreate->getPath()] = $newUuid;
            }

            $dataToInsert = [
                'uuid' => $newUuid,
                'pid' => $getParentUuid($itemToCreate->getPath()),
                'path' => $this->convertToDatabasePath($itemToCreate->getPath()),
                'hash' => $itemToCreate->getHash(),
                'type' => $itemToCreate->isDirectory() ? 'folder' : 'file',
            ];

            // Backwards compatibility
            if ('tl_files' === $this->table) {
                $extension = Path::getExtension($itemToCreate->getPath(), true);

                $dataToInsert['name'] = basename($itemToCreate->getPath());
                $dataToInsert['extension'] = $itemToCreate->isFile() && \strlen($extension) <= 16 ? $extension : '';
                $dataToInsert['tstamp'] = $currentTime;
            }

            if ($this->useLastModified) {
                $dataToInsert['lastModified'] = $allLastModifiedUpdatesByPath[$itemToCreate->getPath()] ?? null;
            }

            $inserts[] = $dataToInsert;
        }

        if ($inserts) {
            $table = $this->connection->quoteSingleIdentifier($this->table);
            $columns = \sprintf('`%s`', implode('`, `', array_keys($inserts[0]))); // "uuid", "pid", …
            $placeholders = \sprintf('(%s)', implode(', ', array_fill(0, \count($inserts[0]), '?'))); // (?, ?, …, ?)

            foreach (array_chunk($inserts, $this->bulkInsertSize) as $chunk) {
                $this->connection->executeQuery(
                    \sprintf(
                        'INSERT INTO %s (%s) VALUES %s',
                        $table,
                        $columns,
                        implode(', ', array_fill(0, \count($chunk), $placeholders)),
                    ),
                    array_merge(...array_map(array_values(...), $chunk)),
                );
            }
        }

        // Updates
        foreach ($changeSet->getItemsToUpdate($this->useLastModified) as $itemToUpdate) {
            $dataToUpdate = [];

            // Backwards compatibility
            if ('tl_files' === $this->table) {
                $dataToUpdate['tstamp'] = $currentTime;
            }

            if ($itemToUpdate->updatesPath()) {
                $dataToUpdate['path'] = $this->convertToDatabasePath($itemToUpdate->getNewPath());
                $dataToUpdate['pid'] = $getParentUuid($itemToUpdate->getNewPath());

                // Backwards compatibility
                if ('tl_files' === $this->table) {
                    $dataToUpdate['name'] = basename($itemToUpdate->getNewPath());

                    $this->connection->update(
                        $this->table,
                        ['extension' => Path::getExtension($itemToUpdate->getNewPath())],
                        [
                            'path' => $this->convertToDatabasePath($itemToUpdate->getExistingPath()),
                            'type' => 'file',
                        ],
                    );
                }
            }

            if ($itemToUpdate->updatesHash()) {
                $dataToUpdate['hash'] = $itemToUpdate->getNewHash();
            }

            if ($itemToUpdate->updatesLastModified()) {
                $dataToUpdate['lastModified'] = $itemToUpdate->getLastModified();
            }

            $this->connection->update(
                $this->table,
                $dataToUpdate,
                ['path' => $this->convertToDatabasePath($itemToUpdate->getExistingPath())],
            );
        }

        // Deletes
        foreach ($changeSet->getItemsToDelete() as $itemToDelete) {
            $this->connection->delete($this->table, [
                'path' => $this->convertToDatabasePath($itemToDelete->getPath()),
                'type' => $itemToDelete->isFile() ? 'file' : 'folder',
            ]);
        }

        $this->connection->commit();
    }

    /**
     * Loads paths from the database that should be considered when synchronizing.
     *
     * This includes all parent directories and - in the case of directories - all
     * resources that reside in it.
     *
     * This method also builds lookup tables for hashes, "last modified" timestamps
     * and UUIDs needed to compute and apply the change set.
     *
     * @param array<string> $searchPaths       non-empty list of search paths
     * @param array<string> $parentDirectories parent directories to consider
     *
     * @return array<array<string|int, string|int|null>>
     *
     * @phpstan-return array{0: DatabasePaths, 1: array<string|int, string>, 2: array<string|int, int|null>, 3: array<string|int, string>}
     */
    private function getDatabaseEntries(array $searchPaths, array $parentDirectories): array
    {
        $dbPaths = [];
        $allHashesByPath = [];
        $allLastModifiedByPath = [];
        $allUuidsByPath = [];

        $items = $this->fetchSyncRows($searchPaths, $parentDirectories);

        $fullScope = '' === $searchPaths[0];

        foreach ($items as [$path, $uuid, $hash, $isDir, $lastModified]) {
            $path = $this->convertToFilesystemPath($path);

            // Include a path if it is either inside the search paths or is a parent
            // directory of it.
            if ($fullScope || $this->inPath($path, $searchPaths) || ($isDir && \in_array($path, $parentDirectories, true))) {
                $dbPaths[$path] = $isDir ? self::RESOURCE_DIRECTORY : self::RESOURCE_FILE;
            }

            $allHashesByPath[$path] = $hash;
            $allLastModifiedByPath[$path] = (int) $lastModified;
            $allUuidsByPath[$path] = $uuid;
        }

        return [$dbPaths, $allHashesByPath, $allLastModifiedByPath, $allUuidsByPath];
    }

    /**
     * @param array<string> $searchPaths
     * @param array<string> $parentDirectories
     *
     * @return list<list<mixed>>
     */
    private function fetchSyncRows(array $searchPaths, array $parentDirectories): array
    {
        $sql = \sprintf(
            "SELECT path, uuid, hash, IF(type = 'folder', 1, 0), %s FROM %s",
            $this->useLastModified ? 'lastModified' : 'NULL',
            $this->connection->quoteSingleIdentifier($this->table),
        );

        // In case we cannot optimize the conditions, return all results
        if (1 !== \count($searchPaths) || '' === $searchPaths[0] || str_ends_with($searchPaths[0], self::PATH_SUFFIX_SHALLOW_DIRECTORY)) {
            return $this->connection->fetchAllNumeric($sql);
        }

        // Include descendants even when a file has replaced a directory
        $path = $this->convertToDatabasePath($searchPaths[0]);
        $platform = $this->connection->getDatabasePlatform();
        $conditions = ['path = ? OR path LIKE ?'];

        // Every lower entry is already a direct child of one of the ancestors
        $root = $this->convertToDatabasePath(explode('/', $searchPaths[0], 2)[0]);
        $parameters = [$root, $platform->escapeStringForLike($path, '\\').'/%'];

        // Recomputing an ancestor's hash needs its direct children, including
        // untouched siblings
        foreach ($parentDirectories as $directory) {
            $directory = $this->convertToDatabasePath($directory);
            $prefix = $platform->escapeStringForLike($directory, '\\').'/';
            $conditions[] = '(path LIKE ? AND path NOT LIKE ?)';

            array_push($parameters, $prefix.'%', $prefix.'%/%');
        }

        return $this->connection->fetchAllNumeric($sql.' WHERE '.implode(' OR ', $conditions), $parameters);
    }

    /**
     * Traverses the filesystem and returns file and directory paths that can be
     * synchronized.
     *
     * Items will always be listed before the directories they reside in (most
     * specific path first).
     *
     * @param array<string> $searchPaths       Non-empty list of search paths
     * @param array<string> $parentDirectories Parent directories to consider
     *
     * @return \Generator<string, int>
     *
     * @phpstan-return FilesystemPaths
     */
    private function getFilesystemPaths(array $searchPaths, array $parentDirectories): \Generator
    {
        $traverseRecursively = function (string $directory, bool $shallow = false) use (&$traverseRecursively): \Generator {
            if ($this->filesystem->fileExists(Path::join($directory, self::FILE_MARKER_EXCLUDED), VirtualFilesystemInterface::BYPASS_DBAFS)) {
                return;
            }

            foreach ($this->filesystem->listContents($directory, false, VirtualFilesystemInterface::BYPASS_DBAFS) as $item) {
                $path = $item->getPath();

                if (!$item->isFile()) {
                    if (!$shallow) {
                        yield from $traverseRecursively($path);
                    }

                    continue;
                }

                // Ignore dot files
                if (str_starts_with(basename($path), '.')) {
                    continue;
                }

                yield $path => self::RESOURCE_FILE;
            }

            // Only yield subdirectories
            if ('' !== $directory) {
                yield $directory => self::RESOURCE_DIRECTORY;
            }
        };

        $analyzeDirectory = function (string $path): array {
            $paths = [];

            foreach ($this->filesystem->listContents($path, false, VirtualFilesystemInterface::BYPASS_DBAFS) as $entry) {
                $paths[$entry->getPath()] = !$entry->isFile();
            }

            return $paths;
        };

        // If a search path does not point to an existing file, we need to determine if
        // it's an existing directory or a non-existing resource. Directories are _only_
        // listed reliably when calling `listContents` on their parent directory (with
        // deep=false). We keep track of existing analyzed paths and store whether they
        // are a directory.
        $analyzedPaths = [];

        foreach ($searchPaths as $searchPath) {
            if ('' === $searchPath) {
                yield from $traverseRecursively($searchPath);

                return;
            }

            $shallow = false;

            if (self::PATH_SUFFIX_SHALLOW_DIRECTORY === substr($searchPath, -2)) {
                $searchPath = rtrim($searchPath, '/');
                $shallow = true;
            }

            if (!$shallow && $this->filesystem->fileExists($searchPath, VirtualFilesystemInterface::BYPASS_DBAFS)) {
                // Yield existing file
                yield $searchPath => self::RESOURCE_FILE;

                continue;
            }

            if (null === ($isDir = $analyzedPaths[$searchPath] ?? null)) {
                // Analyze parent path. Do not use array_merge or array unpacking here, because
                // there could be integer keys!
                $analyzedPaths = $analyzeDirectory(Path::getDirectory($searchPath)) + $analyzedPaths;
                $isDir = $analyzedPaths[$searchPath] ??= false;
            }

            if ($isDir) {
                yield from $traverseRecursively($searchPath, $shallow);

                continue;
            }

            // Yield non-existing (but requested) resource
            yield $searchPath => self::RESOURCE_DOES_NOT_EXIST;
        }

        foreach ($parentDirectories as $parentDirectory) {
            yield $parentDirectory => self::RESOURCE_DIRECTORY;
        }
    }

    /**
     * Returns true if a path is inside any of the given base paths.
     *
     * All provided paths are expected to be normalized and may contain a double slash
     * (//) as suffix.
     *
     * If $considerShallowDirectories is set to false, paths that are directly inside
     * shallow directories (e.g. "foo/bar" in "foo") do NOT yield a truthy result.
     *
     * @param array<string> $basePaths
     */
    private function inPath(string $path, array $basePaths, bool $considerShallowDirectories = true): bool
    {
        foreach ($basePaths as $basePath) {
            // Any sub path
            if (str_starts_with($path.'/', $basePath.'/')) {
                return true;
            }

            if (!$considerShallowDirectories) {
                continue;
            }

            // Direct child of shallow directory
            $basePath = preg_quote(rtrim($basePath, '/'), '@');

            if ($path === $basePath || 1 === preg_match("@^$basePath/[^/]*(//)?$@", $path)) {
                return true;
            }
        }

        return false;
    }

    private function convertToDatabasePath(string $filesystemPath): string
    {
        return Path::join($this->dbPathPrefix, $filesystemPath);
    }

    private function convertToFilesystemPath(string $databasePath): string
    {
        return Path::makeRelative($databasePath, $this->dbPathPrefix);
    }

    /**
     * Returns a normalized list of paths with redundant paths stripped as well as a
     * list of all parent paths that are not covered by the arguments. To denote
     * directories of which only the direct children should be read, we append a
     * double slash (//) as an internal marker.
     *
     * @see DbafsTest::testNormalizesSearchPaths()
     *
     * @return array{0: array<string>, 1: array<string>}
     */
    private function getNormalizedSearchPaths(string ...$paths): array
    {
        $paths = array_map(
            static function (string $path): string {
                $path = trim(Path::canonicalize($path));

                if (Path::isAbsolute($path)) {
                    throw new \InvalidArgumentException(\sprintf('Absolute path "%s" is not allowed when synchronizing.', $path));
                }

                if (str_starts_with($path, '.')) {
                    throw new \InvalidArgumentException(\sprintf('Dot path "%s" is not allowed when synchronizing.', $path));
                }

                return $path;
            },
            $paths,
        );

        if (!$paths || \in_array('', $paths, true)) {
            return [[''], []];
        }

        // Make sure directories appear before their contents
        sort($paths);

        $shallowDirectories = [];
        $deepDirectories = [];

        // Normalize "/**" and "/*" suffixes
        $paths = array_map(
            static function (string $path) use (&$shallowDirectories, &$deepDirectories): string {
                if (preg_match('@^[^*]+/(\*\*?)@', $path, $matches)) {
                    $path = rtrim($path, '/*');

                    if ('*' === $matches[1]) {
                        $shallowDirectories[] = $path;
                    } else {
                        $deepDirectories[] = $path;
                    }
                }

                return $path;
            },
            $paths,
        );

        $shallowDirectories = array_diff($shallowDirectories, $deepDirectories);

        $searchPaths = [];
        $parentPaths = [];

        foreach ($paths as $path) {
            foreach (array_diff($searchPaths, $shallowDirectories) as $scope) {
                if (Path::isBasePath($scope, $path)) {
                    // Path if already covered
                    continue 2;
                }
            }

            $searchPaths[] = $path;
            $parentPath = $path;

            while ('.' !== ($parentPath = \dirname($parentPath))) {
                if (\in_array($parentPath, $parentPaths, true) || \in_array($parentPath, $shallowDirectories, true)) {
                    // Parent path is already covered
                    break;
                }

                $parentPaths[] = $parentPath;
            }
        }

        // Append marker for shallow directories
        foreach ($shallowDirectories as $directory) {
            $searchPaths[array_search($directory, $searchPaths, true)] = $directory.self::PATH_SUFFIX_SHALLOW_DIRECTORY;
        }

        rsort($parentPaths);

        return [$searchPaths, $parentPaths];
    }

    private function isReservedColumn(string $column): bool
    {
        $column = strtolower($column);

        return \in_array($column, self::RESERVED_COLUMNS, true)
            || ('tl_files' === $this->table && \in_array($column, self::LEGACY_TL_FILES_COLUMNS, true));
    }

    /**
     * @return array<string, mixed>
     */
    private function getLegacyMetadataUpdates(string $path, string $uuid, ExtraMetadata $metadata): array
    {
        $event = new StoreDbafsMetadataEvent($this->table, ['uuid' => $uuid, 'path' => $path], $metadata);
        $this->eventDispatcher->dispatch($event);

        $data = array_filter(
            $event->getRow(),
            fn (string $column): bool => !$this->isReservedColumn($column) && !isset($this->mappedColumns[strtolower($column)]),
            ARRAY_FILTER_USE_KEY,
        );

        if (!$data) {
            return [];
        }

        // Legacy listeners do not declare their columns, so check them against the schema.
        $columns = array_map(
            static fn (Column $column): string => $column->getObjectName()->getIdentifier()->getValue(),
            $this->connection->createSchemaManager()->introspectTableColumnsByUnquotedName($this->table),
        );

        return array_intersect_key($data, array_flip($columns));
    }
}
