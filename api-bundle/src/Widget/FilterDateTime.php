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
use Contao\DataContainer;

/**
 * @internal
 */
final class FilterDateTime
{
    /**
     * Returns the schema of a back end date filter, which matches a day, month or year.
     */
    public static function getPeriodSchema(array $config): array|null
    {
        $period = match ($config['flag'] ?? null) {
            DataContainer::SORT_DAY_ASC, DataContainer::SORT_DAY_DESC, DataContainer::SORT_DAY_BOTH => 'day',
            DataContainer::SORT_MONTH_ASC, DataContainer::SORT_MONTH_DESC, DataContainer::SORT_MONTH_BOTH => 'month',
            DataContainer::SORT_YEAR_ASC, DataContainer::SORT_YEAR_DESC, DataContainer::SORT_YEAR_BOTH => 'year',
            default => null,
        };

        if (null === $period) {
            return null;
        }

        return ['type' => 'string', 'format' => 'date-time', 'description' => 'ISO 8601 date-time inside the '.$period.', or an empty string for records without a date.'];
    }

    public static function toTimestamp(string $value): int
    {
        try {
            // The stored timestamps have no fractional seconds
            $date = \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, preg_replace('/^(.{19})\.\d+/', '$1', $value));
        } catch (\ValueError) {
            $date = false;
        }

        if (false === $date || false !== \DateTimeImmutable::getLastErrors()) {
            throw new InvalidInputException('Use an ISO 8601 date-time like 2024-05-01T00:00:00+00:00.');
        }

        return $date->getTimestamp();
    }
}
