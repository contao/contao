<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\ApiBundle\Widget;

use Contao\ApiBundle\Exception\InvalidInputException;

interface FilterableWidgetConverterInterface extends WidgetConverterInterface
{
    /**
     * Describes the value a collection is filtered by, given the schema of the field
     * or of one of its members if the field stores multiple values.
     */
    public function getFilterSchema(array $config, array $schema): array;

    /**
     * Converts a filter value to the stored value the records are compared with.
     *
     * @param array $schema The schema returned by getFilterSchema()
     *
     * @throws InvalidInputException if the value does not match the filter schema
     */
    public function convertToFilterValue(string $value, array $config, array $schema): string;
}
