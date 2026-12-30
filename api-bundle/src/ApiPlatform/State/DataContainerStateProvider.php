<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\ApiBundle\ApiPlatform\State;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\State\Pagination\Pagination;
use ApiPlatform\State\ProviderInterface;
use Contao\ApiBundle\DataContainer\DataContainerContext;
use Contao\ApiBundle\DataContainer\PartialDataContainerPage;
use Contao\ApiBundle\DataContainer\TableDataContainerRecords;
use Contao\ApiBundle\Dto\DataContainerRecord;

/**
 * @implements ProviderInterface<DataContainerRecord>
 */
final class DataContainerStateProvider implements ProviderInterface
{
    public function __construct(
        private readonly TableDataContainerRecords $records,
        private readonly Pagination $pagination,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array|object|null
    {
        $table = $this->getTable($operation);
        if (null === $table) {
            return null;
        }

        $dataContainerContext = DataContainerContext::fromOperation($operation, $uriVariables);

        if ($operation instanceof CollectionOperationInterface) {
            return $this->provideCollection($table, $operation, $context, $dataContainerContext);
        }

        if ($operation instanceof Get) {
            $id = $uriVariables['id'] ?? null;

            return null === $id ? null : $this->records->find($table, $id, $dataContainerContext, $this->getProperties($this->getQuery($context)));
        }

        if ($operation instanceof Patch || $operation instanceof Delete) {
            $id = $uriVariables['id'] ?? null;

            return null === $id ? null : $this->records->find($table, $id, $dataContainerContext);
        }

        return null;
    }

    private function provideCollection(string $table, Operation $operation, array $context, DataContainerContext $dataContainerContext): PartialDataContainerPage
    {
        $context['filters'] = $this->getQuery($context);
        [$page, , $itemsPerPage] = $this->pagination->getPagination($operation, $context);

        if ($itemsPerPage < 1) {
            throw new InvalidArgumentException('The itemsPerPage must be a positive integer.');
        }

        return $this->records->list($table, $page, $dataContainerContext, $itemsPerPage, $this->getSort($context['filters']), $this->getFilter($context['filters']), $this->getSearch($context['filters']), $this->getProperties($context['filters']));
    }

    /**
     * @return list<string>
     */
    private function getSort(array $filters): array
    {
        $sort = $filters['sort'] ?? null;

        if (null === $sort) {
            return [];
        }

        if (!\is_string($sort)) {
            throw new InvalidArgumentException('The sort must be a comma-separated string.');
        }

        $choices = array_map(trim(...), explode(',', $sort));

        if (1 !== \count($choices) || '' === $choices[0]) {
            throw new InvalidArgumentException('Exactly one sorting choice is currently supported.');
        }

        return $choices;
    }

    /**
     * @return array<string, string>
     */
    private function getFilter(array $filters): array
    {
        $filter = $filters['filter'] ?? null;

        if (null === $filter) {
            return [];
        }

        if (!\is_array($filter) || !$this->isFieldValueMap($filter)) {
            throw new InvalidArgumentException('The filter must map each field name to a single value, e.g. filter[published]=1.');
        }

        return $filter;
    }

    /**
     * @return array<string, string>
     */
    private function getSearch(array $filters): array
    {
        $search = $filters['search'] ?? null;

        if (null === $search) {
            return [];
        }

        if (!\is_array($search) || !$this->isFieldValueMap($search)) {
            throw new InvalidArgumentException('The search must map a field name to a value, e.g. search[headline]=contao.');
        }

        if (1 !== \count($search)) {
            throw new InvalidArgumentException('Exactly one search field is supported.');
        }

        return $search;
    }

    /**
     * @return list<string>|null
     */
    private function getProperties(array $filters): array|null
    {
        $properties = $filters['properties'] ?? null;

        if (null === $properties) {
            return null;
        }

        if (\is_string($properties)) {
            $properties = array_map(trim(...), explode(',', $properties));
        }

        if (!\is_array($properties) || [] === $properties || !array_is_list($properties) || array_filter($properties, static fn (mixed $property): bool => !\is_string($property) || '' === $property)) {
            throw new InvalidArgumentException('The properties must be a list of field names, e.g. properties[]=title&properties[]=pid or properties=title,pid.');
        }

        return array_values(array_unique($properties));
    }

    private function getQuery(array $context): array
    {
        return ($context['filters'] ?? []) + (($context['request'] ?? null)?->query->all() ?? []);
    }

    private function isFieldValueMap(array $values): bool
    {
        foreach ($values as $field => $value) {
            if (!\is_string($field) || '' === $field || !\is_string($value)) {
                return false;
            }
        }

        return true;
    }

    private function getTable(Operation $operation): string|null
    {
        $table = $operation->getExtraProperties()['contao']['table'] ?? null;

        return \is_string($table) && '' !== $table ? $table : null;
    }
}
