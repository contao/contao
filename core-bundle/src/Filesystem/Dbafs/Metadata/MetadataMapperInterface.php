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

/**
 * Maps metadata fields exposed through ExtraMetadata to database columns and back. The
 * DBAFS reads and writes the rows and calls the mapper to convert the values.
 *
 * Register the mapper as a service with the
 * "contao.filesystem.dbafs_metadata_mapper" tag and set the "dbafs" attribute to
 * the name of the target DBAFS. Within a DBAFS, each field and column can belong
 * to only one mapper.
 *
 * The examples below map a single Location object to two nullable columns.
 *
 * @experimental
 */
interface MetadataMapperInterface
{
    /**
     * Declare all fields this mapper provides, including those that may be absent on
     * individual files.
     *
     *     yield new MetadataField('location', Location::class);
     *
     * @return iterable<MetadataField>
     */
    public function getFields(): iterable;

    /**
     * List all columns this mapper reads or writes. A field can span several columns,
     * and several fields can share a column within the same mapper.
     *
     * Declare the columns in the database schema separately, e.g. via the DCA or a
     * Doctrine entity. Registering a mapper does not create columns. Columns managed
     * by the DBAFS itself are reserved.
     *
     *     return ['location_lat', 'location_long'];
     *
     * @return list<string>
     */
    public function getColumns(): array;

    /**
     * Convert the raw column values to the PHP types declared in getFields(). Omit
     * fields for which the row contains no value.
     *
     *     if (!isset($row['location_lat'], $row['location_long'])) {
     *         return new ExtraMetadata();
     *     }
     *
     *     return new ExtraMetadata([
     *         'location' => new Location((float) $row['location_lat'], (float) $row['location_long']),
     *     ]);
     *
     * @param array<string, mixed> $row Only the columns declared in getColumns()
     */
    public function fromDatabase(array $row): ExtraMetadata;

    /**
     * Convert the complete set of values for this mapper to database columns. Clear
     * fields missing from $metadata by returning the appropriate empty values for
     * their columns. Omitting a column leaves it unchanged. Only return columns
     * declared in getColumns().
     *
     *     $location = $metadata->get('location');
     *
     *     return [
     *         'location_lat' => $location?->latitude,
     *         'location_long' => $location?->longitude,
     *     ];
     *
     * @param ExtraMetadata $metadata Only the fields declared in getFields()
     *
     * @return array<string, mixed> Values keyed by database column
     */
    public function toDatabase(ExtraMetadata $metadata): array;
}
