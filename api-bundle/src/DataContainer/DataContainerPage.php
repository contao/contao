<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\ApiBundle\DataContainer;

use ApiPlatform\State\Pagination\PaginatorInterface;
use Contao\ApiBundle\Dto\DataContainerRecord;

/**
 * @implements PaginatorInterface<DataContainerRecord>
 */
final class DataContainerPage extends PartialDataContainerPage implements PaginatorInterface
{
    public function __construct(
        array $records,
        int $page,
        int $itemsPerPage,
        private readonly int $totalItems,
        private readonly bool $truncated = false,
    ) {
        parent::__construct($records, $page, $itemsPerPage);
    }

    public function getLastPage(): float
    {
        return max(1, ceil($this->totalItems / $this->getItemsPerPage()));
    }

    public function getTotalItems(): float
    {
        return $this->totalItems;
    }

    /**
     * Whether more records exist than the listing can return.
     */
    public function isTruncated(): bool
    {
        return $this->truncated;
    }
}
