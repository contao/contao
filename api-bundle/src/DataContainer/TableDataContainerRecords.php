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

use ApiPlatform\Validator\Exception\ValidationException;
use Contao\ApiBundle\Dto\DataContainerMove;
use Contao\ApiBundle\Dto\DataContainerRecord;
use Contao\ApiBundle\Exception\InvalidInputException;
use Contao\ApiBundle\Exception\ResourceNotFoundException;
use Contao\Controller;
use Contao\CoreBundle\DataContainer\DcaRequestSwitcher;
use Contao\CoreBundle\DataContainer\DcaUrlAnalyzer;
use Contao\CoreBundle\Exception\AccessDeniedException;
use Contao\CoreBundle\Exception\ResponseException;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Session\Attribute\ArrayAttributeBag;
use Contao\DataContainer;
use Contao\DC_Table;
use Contao\System;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\RetryableException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class TableDataContainerRecords
{
    public function __construct(
        private readonly DataContainerRecordMapper $mapper,
        private readonly Connection $connection,
        private readonly ContaoFramework $framework,
        private readonly RequestStack $requestStack,
        private readonly DcaUrlAnalyzer $urlAnalyzer,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly DcaRequestSwitcher $requestSwitcher,
    ) {
    }

    /**
     * @param list<string>|null $properties
     */
    public function find(string $table, int|string $id, DataContainerContext|null $context = null, array|null $properties = null): DataContainerRecord|null
    {
        $this->validateContext($context);

        return $this->run(
            $table,
            ['id' => $id, 'act' => 'show'],
            function (DC_Table $dc) use ($table, $context, $properties): DataContainerRecord|null {
                if (null !== $properties) {
                    $this->mapper->validateProperties($table, $properties);
                }

                $row = $dc->getCurrentRecord();

                if (null !== $row) {
                    $this->validateParent($row, $context?->getImmediateParent());
                }

                return null === $row ? null : $this->mapper->fromRow($table, $row, $properties);
            },
        );
    }

    /**
     * @param list<string>              $sort
     * @param array<string, string|int> $filter
     * @param array<string, string>     $search
     * @param list<string>|null         $properties
     */
    public function list(string $table, int $page = 1, DataContainerContext|null $context = null, int $itemsPerPage = PartialDataContainerPage::DEFAULT_ITEMS_PER_PAGE, array $sort = [], array $filter = [], array $search = [], array|null $properties = null): PartialDataContainerPage
    {
        if ($page < 1 || $itemsPerPage < 1) {
            throw new InvalidInputException('The page and itemsPerPage must be positive integers.');
        }

        if ($page - 1 > intdiv(PHP_INT_MAX, $itemsPerPage)) {
            throw new InvalidInputException(\sprintf('The page must not exceed %d for a page size of %d.', intdiv(PHP_INT_MAX, $itemsPerPage) + 1, $itemsPerPage));
        }

        if (\count($sort) > 1 || (isset($sort[0]) && !\is_string($sort[0]))) {
            throw new InvalidInputException('Exactly one sorting choice is currently supported.');
        }

        foreach ($filter as $field => $value) {
            if (!\is_string($field) || '' === $field || (!\is_string($value) && !\is_int($value))) {
                throw new InvalidInputException('The filter must map each field name to a single value.');
            }
        }

        if (\count($search) > 1) {
            throw new InvalidInputException('Exactly one search field is supported.');
        }

        if ($search && (!\is_string(array_key_first($search)) || '' === array_key_first($search) || !\is_string(reset($search)))) {
            throw new InvalidInputException('The search must map a field name to a value.');
        }

        $this->validateContext($context);

        $offset = ($page - 1) * $itemsPerPage;

        return $this->run(
            $table,
            ['act' => 'select'] + $this->getParentParameters($context),
            function (DC_Table $dc, Request $request, ArrayAttributeBag $bag) use ($table, $page, $offset, $itemsPerPage, $sort, $filter, $search, $properties): PartialDataContainerPage {
                if (null !== $properties) {
                    $this->mapper->validateProperties($table, $properties);
                }

                if (isset($sort[0])) {
                    $this->setPanelValue($bag, 'sorting', $table, $sort[0]);
                }

                if ($filter) {
                    $key = DataContainer::MODE_PARENT === (int) ($GLOBALS['TL_DCA'][$table]['list']['sorting']['mode'] ?? 0) ? $table.'_'.$dc->currentPid : $table;
                    $this->setPanelValue($bag, 'filter', $key, $this->mapper->toFilterValues($table, array_map(strval(...), $filter)));
                }

                if ($search) {
                    $this->setPanelValue($bag, 'search', $table, ['field' => array_key_first($search), 'value' => ltrim(reset($search), '*')]);
                }

                $tree = \in_array((int) ($GLOBALS['TL_DCA'][$table]['list']['sorting']['mode'] ?? 0), [DataContainer::MODE_TREE, DataContainer::MODE_TREE_EXTENDED], true);
                $rows = $this->getListingRecords($dc, $offset, $itemsPerPage, $tree);
                $records = array_map(fn ($row) => $this->mapper->fromRow($table, $row, $properties), \array_slice($rows, $offset, $itemsPerPage));

                if ($tree) {
                    return new DataContainerPage($records, $page, $itemsPerPage, \count($rows), $dc->isTreeRecordLimitReached());
                }

                return new PartialDataContainerPage($records, $page, $itemsPerPage);
            },
        );
    }

    public function create(DataContainerRecord $record, DataContainerContext|null $context = null): DataContainerRecord
    {
        if (null !== $record->id) {
            throw new InvalidInputException('The record identifier is generated by the server.');
        }

        $this->validateContext($context);

        $parent = $context?->getImmediateParent();

        if (null !== $parent) {
            if (\array_key_exists('pid', $record->data) || \array_key_exists('ptable', $record->data)) {
                throw new InvalidInputException('The parent record is given by the route and cannot be set in the payload.');
            }

            $record = new DataContainerRecord($record->table, ['pid' => $parent['id'], 'ptable' => $parent['table']] + $record->data);
        } elseif (\array_key_exists('pid', $record->data)) {
            $record = new DataContainerRecord($record->table, ['pid' => $this->mapper->toParentIdentifier($record->table, $record->data['pid'])] + $record->data);
        }

        $parameters = ['act' => 'create', 'pid' => $record->data['pid'] ?? 0, 'mode' => DataContainer::PASTE_INTO_APPEND];

        if (isset($record->data['ptable'])) {
            $parameters['ptable'] = $record->data['ptable'];
        }

        return $this->write(
            $record,
            $parameters,
            function (DC_Table $dc) use ($record, $context): DataContainerRecord {
                $response = $this->runBackendAction($dc->create(...));
                parse_str(parse_url((string) $response->headers->get('Location', ''), PHP_URL_QUERY) ?? '', $parameters);

                $id = filter_var($parameters['id'] ?? null, FILTER_VALIDATE_INT);

                if (false === $id || $id < 1 || 'edit' !== ($parameters['act'] ?? null)) {
                    throw new InvalidInputException('The data container did not redirect to a newly created record.');
                }

                return $this->editRecord(new DataContainerRecord($record->table, array_diff_key($record->data, array_flip(['pid', 'ptable'])), $id), true, $context);
            },
        );
    }

    public function update(DataContainerRecord $record, DataContainerContext|null $context = null): DataContainerRecord
    {
        $this->validateContext($context);

        return $this->editRecord($record, context: $context);
    }

    public function move(string $table, int|string $id, DataContainerMove $move, DataContainerContext|null $context = null): DataContainerRecord
    {
        $this->validateContext($context);

        $move = $this->resolveDestination($table, $id, $move, $context);

        return $this->write(
            new DataContainerRecord($table, [], $id),
            ['act' => 'cut', 'id' => $id] + $move->getParameters(),
            function (DC_Table $dc) use ($table, $move, $context): DataContainerRecord {
                if (null === ($row = $dc->getCurrentRecord())) {
                    throw new ResourceNotFoundException('The record no longer exists.');
                }

                $this->validateParent($row, $context?->getImmediateParent());

                if (null !== $move->ptable && $move->ptable !== $dc->parentTable) {
                    throw new InvalidInputException('The destination parent table is not supported by this data container.');
                }

                $this->validateDestination($dc, $table, $move);

                $parameters = $move->getParameters();
                $dc->cut(true, $parameters['pid'], $parameters['mode']);

                return $this->mapper->fromRow($table, $dc->getCurrentRecord());
            },
        );
    }

    public function delete(DataContainerRecord $record, DataContainerContext|null $context = null): void
    {
        $this->validateContext($context);

        $this->write(
            $record,
            ['act' => 'delete', 'id' => $record->id],
            function (DC_Table $dc) use ($context): void {
                if (null === ($row = $dc->getCurrentRecord())) {
                    throw new ResourceNotFoundException('The record no longer exists.');
                }

                $this->validateParent($row, $context?->getImmediateParent());

                $dc->delete(true);
            },
        );
    }

    private function editRecord(DataContainerRecord $record, bool $create = false, DataContainerContext|null $context = null): DataContainerRecord
    {
        return $this->write(
            $record,
            ['act' => 'edit', 'id' => $record->id],
            function (DC_Table $dc) use ($record, $create, $context): DataContainerRecord {
                $parent = $context?->getImmediateParent();

                if (null !== $parent && null !== ($row = $dc->getCurrentRecord())) {
                    $this->validateParent($row, $parent);
                }

                $this->editWithData($dc, $record, $create);
                DataContainer::clearCurrentRecordCache($record->id, $record->table);

                return $this->mapper->fromRow($record->table, $dc->getCurrentRecord());
            },
        );
    }

    private function setPanelValue(ArrayAttributeBag $bag, string $name, string $key, mixed $value): void
    {
        $values = $bag->get($name);
        $values = \is_array($values) ? $values : [];
        $values[$key] = $value;

        $bag->set($name, $values);
    }

    private function getListingRecords(DC_Table $dc, int $offset, int $itemsPerPage, bool $tree): array
    {
        if ($tree) {
            $dc->setLimit($itemsPerPage, $offset);
        } else {
            // Stop after the requested page without overflowing at the largest valid offset
            $dc->setLimit($offset > PHP_INT_MAX - $itemsPerPage ? PHP_INT_MAX : $offset + $itemsPerPage);
        }

        $records = [];

        foreach ($dc->showAll() as $id) {
            try {
                $row = $dc->getCurrentRecord($id);
            } catch (AccessDeniedException) {
                // Visible root trails can contain labels for inaccessible ancestors
                continue;
            }

            if (null !== $row) {
                $records[] = $row;
            }
        }

        return $records;
    }

    private function editWithData(DC_Table $dc, DataContainerRecord $record, bool $create): void
    {
        $row = $dc->getCurrentRecord();

        if (null === $row) {
            throw new ResourceNotFoundException('The record no longer exists.');
        }

        $draft = 0 === (int) ($row['tstamp'] ?? 1);
        $previousFields = $create || $draft ? [] : $this->getPaletteFields($dc);
        $values = $this->mapper->toFormValues($record->table, $record->data);

        $request = $this->requestStack->getCurrentRequest();
        $main = $this->requestStack->getMainRequest();

        $previous = $request->request->all();
        $errors = $main->attributes->get('_contao_widget_errors');
        $main->attributes->remove('_contao_widget_errors');

        try {
            $submitOnChangeValues = array_filter(
                $values,
                static fn (string $field): bool => true === ($GLOBALS['TL_DCA'][$record->table]['fields'][$field]['eval']['submitOnChange'] ?? false),
                ARRAY_FILTER_USE_KEY,
            );

            if ($submitOnChangeValues) {
                // These fields can change the palette and field options, so persist them in
                // their own back end request before submitting the complete request data against
                // the updated DCA state
                $this->run(
                    $record->table,
                    ['act' => 'edit', 'id' => $record->id],
                    function (DC_Table $dc, Request $request) use ($submitOnChangeValues): void {
                        $request->request->replace(['FORM_SUBMIT' => $dc->table, ...$submitOnChangeValues]);

                        $this->submitFormValues($dc, $submitOnChangeValues, []);
                    },
                );
            }

            $request->request->replace(['FORM_SUBMIT' => $dc->table, ...$values]);
            $fields = array_diff($this->getPaletteFields($dc), $previousFields, array_keys($values));

            if (!$create && !$draft) {
                // Only newly active mandatory fields need defaults during a partial update
                $fields = array_filter($fields, static fn ($field) => $GLOBALS['TL_DCA'][$record->table]['fields'][$field]['eval']['mandatory'] ?? false);
            }

            $defaults = $this->mapper->toFormDefaults($record->table, $row, $fields);
            $this->submitFormValues($dc, $values, $defaults);
        } finally {
            $request->request->replace($previous);
            $main->attributes->remove('_contao_widget_errors');

            if (null !== $errors) {
                $main->attributes->set('_contao_widget_errors', $errors);
            }
        }
    }

    private function submitFormValues(DC_Table $dc, array $values, array $defaults): void
    {
        foreach (array_diff(array_keys($values), $this->getPaletteFields($dc)) as $field) {
            throw new InvalidInputException('Field "'.$field.'" is not available in the current palette.');
        }

        // Submit optional creation defaults too, so callbacks such as alias generation run
        $this->requestStack->getCurrentRequest()->request->add($defaults);

        $this->runBackendAction($dc->edit(...));

        if ($this->requestStack->getMainRequest()->attributes->has('_contao_widget_errors')) {
            $this->throwValidationError();
        }
    }

    /**
     * @return list<string>
     */
    private function getPaletteFields(DC_Table $dc): array
    {
        return array_values(array_filter(array_map(trim(...), preg_split('/[,;]/', $dc->getPalette())), static fn ($field) => isset($GLOBALS['TL_DCA'][$dc->table]['fields'][$field])));
    }

    private function validateDestination(DC_Table $dc, string $table, DataContainerMove $move): void
    {
        if (0 === $move->target) {
            return;
        }

        $destinationTable = 'after' === $move->position ? $table : ($dc->parentTable ?: $table);
        $destination = $dc->getCurrentRecord($move->target, $destinationTable);

        if (null === $destination && 'after' !== $move->position && null === $move->ptable && ($GLOBALS['TL_DCA'][$table]['config']['dynamicPtable'] ?? false)) {
            throw new ResourceNotFoundException(\sprintf('The destination record does not exist in %1$s. Without "ptable", the target ID is a record of %1$s. To move into another parent table, send "ptable" (e.g. "tl_content" to move into an element group) or the destination IRI as "target".', $destinationTable));
        }

        if (null === $destination) {
            throw new ResourceNotFoundException('The destination record does not exist.');
        }

        if ('after' === $move->position && !empty($destination['ptable']) && $destination['ptable'] !== $dc->parentTable) {
            throw new InvalidInputException('Specify the destination record’s parent table when moving between dynamic parents.');
        }
    }

    private function resolveDestination(string $table, int|string $id, DataContainerMove $move, DataContainerContext|null $context): DataContainerMove
    {
        if (\is_int($move->target)) {
            return $move;
        }

        return $this->run(
            $table,
            ['id' => $id, 'act' => 'show'],
            function (DC_Table $dc) use ($table, $move, $context): DataContainerMove {
                $dynamic = (bool) ($GLOBALS['TL_DCA'][$table]['config']['dynamicPtable'] ?? false);

                $tables = match (true) {
                    'after' === $move->position => [$table],
                    null !== $move->ptable => [$move->ptable],
                    $dynamic => $this->getParentTables($dc, $table, $context),
                    default => [$dc->parentTable ?: $table],
                };

                $destination = $this->mapper->toRecordIdentifier($move->target, $tables);

                return new DataContainerMove($destination['id'], $move->position, $dynamic && 'after' !== $move->position ? $destination['table'] : $move->ptable);
            },
        );
    }

    /**
     * @return list<string>
     */
    private function getParentTables(DC_Table $dc, string $table, DataContainerContext|null $context): array
    {
        $parents = array_diff(array_column($context?->getParents() ?? [], 'table'), [$table]);
        $tables = [end($parents) ?: $dc->parentTable];

        if (\in_array($table, (array) ($GLOBALS['TL_DCA'][$table]['config']['ctable'] ?? []), true)) {
            $tables[] = $table;
        }

        return array_values(array_unique(array_filter($tables)));
    }

    private function getParentParameters(DataContainerContext|null $context): array
    {
        $parent = $context?->getImmediateParent();

        return null === $parent ? [] : ['id' => $parent['id'], 'ptable' => $parent['table']];
    }

    private function validateContext(DataContainerContext|null $context): void
    {
        $previous = null;

        foreach ($context?->getParents() ?? [] as $parent) {
            $row = $this->run(
                $parent['table'],
                ['id' => $parent['id'], 'act' => 'show'],
                static fn (DC_Table $dc): array|null => $dc->getCurrentRecord(),
            );

            if (null === $row) {
                throw new ResourceNotFoundException('The parent record does not exist.');
            }

            $this->validateParent($row, $previous);

            $previous = $parent;
        }
    }

    /**
     * @param array{table: string, id: int}|null $parent
     */
    private function validateParent(array $row, array|null $parent): void
    {
        if (null === $parent) {
            return;
        }

        if ((int) ($row['pid'] ?? 0) !== $parent['id'] || (!empty($row['ptable']) && $row['ptable'] !== $parent['table'])) {
            throw new ResourceNotFoundException('The record does not belong to the requested parent.');
        }
    }

    private function runBackendAction(callable $action): Response
    {
        try {
            $action();
        } catch (ResponseException $exception) {
            if (!$exception->getResponse()->isRedirect()) {
                throw $exception;
            }

            return $exception->getResponse();
        }

        $this->throwValidationError();
    }

    private function throwValidationError(): never
    {
        if ($violations = $this->requestStack->getMainRequest()->attributes->get('_contao_widget_errors')) {
            throw new ValidationException($violations);
        }

        throw new InvalidInputException('The data container rejected the submitted fields.');
    }

    private function write(DataContainerRecord $record, array $parameters, callable $callback): mixed
    {
        try {
            if ($this->connection->isTransactionActive()) {
                return $this->run($record->table, $parameters, $callback);
            }

            return $this->connection->transactional(fn () => $this->run($record->table, $parameters, $callback));
        } catch (RetryableException $exception) {
            throw new ConflictHttpException('The record could not be saved because of a concurrent write. Retry the request.', $exception);
        } finally {
            // A rollback must not leave records from the failed write in the static cache
            DataContainer::clearCurrentRecordCache(table: $record->table);
        }
    }

    private function run(string $table, array $parameters, callable $callback): mixed
    {
        $this->framework->initialize();

        $system = $this->framework->getAdapter(System::class);
        $system->loadLanguageFile('default');
        $system->loadLanguageFile('modules');

        $request = $this->createRequest($table, $parameters);
        $bag = $request->getSession()->getBag('contao_backend');

        if (!$bag instanceof ArrayAttributeBag) {
            throw new \LogicException('The backend session bag is not available.');
        }

        return $this->requestSwitcher->runWithRequest(
            $request,
            function () use ($table, $callback, $request, $bag) {
                $this->framework->getAdapter(Controller::class)->loadDataContainer($table);
                $driver = DataContainer::getDriverForTable($table);

                if (!\is_string($driver) || !is_a($driver, DC_Table::class, true)) {
                    throw new ResourceNotFoundException('The resource is not backed by a table data container.');
                }

                /** @var DC_Table $dc */
                $dc = $this->framework->createInstance($driver, [$table]);
                $dc->setApiMode();

                return $callback($dc, $request, $bag);
            },
        );
    }

    private function createRequest(string $table, array $parameters): Request
    {
        $parent = $this->requestStack->getCurrentRequest();

        if (!$parent) {
            throw new \LogicException('Data container operations require a request context.');
        }

        if (isset($parameters['ptable'])) {
            $this->validateParentTable($table, $parameters['ptable']);
        }

        $url = $this->urlAnalyzer->getEditUrl($parameters['ptable'] ?? $table, (int) (isset($parameters['ptable']) ? ($parameters['pid'] ?? $parameters['id'] ?? 0) : ($parameters['id'] ?? $parameters['pid'] ?? 0)));
        parse_str(parse_url($url ?? '', PHP_URL_QUERY) ?? '', $query);

        $parameters += ['table' => $table, 'do' => $query['do'] ?? null];
        $url = $this->urlGenerator->generate('contao_backend', $parameters);
        $method = \in_array($parameters['act'] ?? null, ['show', 'select'], true) ? 'GET' : 'POST';

        // Build a backend request instead of inheriting API routing or client
        // control parameters
        $request = Request::create($parent->getSchemeAndHttpHost().$url, $method, cookies: $parent->cookies->all(), server: array_intersect_key($parent->server->all(), array_flip(['SCRIPT_NAME', 'SCRIPT_FILENAME', 'SERVER_PROTOCOL'])));
        $request->attributes->add(['_route' => 'contao_backend', '_scope' => 'backend', '_stateless' => true, '_locale' => $parent->getLocale()]);

        // A nested back end request continues the session of its parent, so the edit
        // pass of a create finds the new record in the session
        if ('contao_backend' === $parent->attributes->get('_route') && $parent->attributes->getBoolean('_stateless') && $parent->hasSession()) {
            $request->setSession($parent->getSession());

            return $request;
        }

        // Keep backend UI state isolated from the API request
        $session = new Session(new MockArraySessionStorage());

        $bag = new ArrayAttributeBag('_contao_be_attributes');
        $bag->setName('contao_backend');

        $session->registerBag($bag);
        $request->setSession($session);

        return $request;
    }

    private function validateParentTable(string $table, string $parentTable): void
    {
        $this->framework->getAdapter(Controller::class)->loadDataContainer($table);

        if (($GLOBALS['TL_DCA'][$table]['config']['ptable'] ?? null) === $parentTable) {
            return;
        }

        foreach ($GLOBALS['BE_MOD'] ?? [] as $modules) {
            if (!\is_array($modules)) {
                continue;
            }

            foreach ($modules as $module) {
                if (!\is_array($module)) {
                    continue;
                }

                $tables = $module['tables'] ?? null;

                if (\is_array($tables) && \in_array($table, $tables, true) && \in_array($parentTable, $tables, true)) {
                    return;
                }
            }
        }

        throw new InvalidInputException('The parent table is not supported by this data container.');
    }
}
