<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Contao;

use Contao\Config;
use Contao\Controller;
use Contao\CoreBundle\Csrf\ContaoCsrfTokenManager;
use Contao\CoreBundle\DataContainer\VirtualFieldsHandler;
use Contao\CoreBundle\Doctrine\DBAL\Hierarchy;
use Contao\CoreBundle\Exception\AccessDeniedException;
use Contao\CoreBundle\Exception\ResponseException;
use Contao\CoreBundle\Routing\PageFinder;
use Contao\CoreBundle\Session\Attribute\ArrayAttributeBag;
use Contao\CoreBundle\Tests\TestCase;
use Contao\Database;
use Contao\Database\Result as DatabaseResult;
use Contao\Database\Statement;
use Contao\DataContainer;
use Contao\DC_Table;
use Contao\DcaExtractor;
use Contao\DcaLoader;
use Contao\Input;
use Contao\System;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\PDO\Exception as PdoException;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Result;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class DcTableTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['TL_DCA'], $GLOBALS['TL_LANG'], $GLOBALS['TL_MIME']);

        $this->resetStaticProperties([System::class, Config::class, Controller::class, DataContainer::class, Database::class, Input::class, DcaExtractor::class, DcaLoader::class]);

        parent::tearDown();
    }

    #[DataProvider('provideInsertPositions')]
    public function testDeterminesTheParentForInsertPositions(string $action, int $mode, int $expected): void
    {
        $stack = new RequestStack();
        $stack->push(Request::create('/contao?act='.$action.'&pid=252&mode='.$mode));

        $container = $this->getContainerWithContaoConfiguration();
        $container->set('request_stack', $stack);

        System::setContainer($container);

        $dc = $this->getMockBuilder(DC_Table::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getCurrentRecord'])
            ->getMock()
        ;
        $dc
            ->expects(DataContainer::PASTE_AFTER === $mode ? $this->once() : $this->never())
            ->method('getCurrentRecord')
            ->with(252)
            ->willReturn(['id' => 252, 'pid' => 5, 'ptable' => 'tl_article'])
        ;

        new \ReflectionProperty($dc, 'ptable')->setValue($dc, 'tl_content');

        $this->assertSame($expected, new \ReflectionMethod(DC_Table::class, 'findCurrentPid')->invoke($dc));
    }

    public static function provideInsertPositions(): iterable
    {
        foreach (['create', 'cut', 'copy', 'cutAll', 'copyAll'] as $action) {
            yield $action.' into first' => [$action, DataContainer::PASTE_INTO, 252];
            yield $action.' into last' => [$action, DataContainer::PASTE_INTO_APPEND, 252];
            yield $action.' after sibling' => [$action, DataContainer::PASTE_AFTER, 5];
        }
    }

    #[DataProvider('provideListPositions')]
    public function testMovesRecordsWithoutAParentWithinTheList(array $records, int $id, int $pid, int $mode, string|null $limit, array $expected, array $root = []): void
    {
        $bag = new ArrayAttributeBag('_contao_be_attributes');
        $bag->setName('contao_backend');

        $session = new Session(new MockArraySessionStorage());
        $session->registerBag($bag);
        $session->getBag('contao_backend')->set('filter', ['tl_test' => ['limit' => $limit]]);

        $request = Request::create('/contao');
        $request->setSession($session);

        $stack = new RequestStack();
        $stack->push($request);

        $container = $this->getContainerWithContaoConfiguration();
        $container->set('request_stack', $stack);

        System::setContainer($container);

        $rows = array_map(static fn (int $id, int $sorting) => ['id' => $id, 'sorting' => $sorting], array_keys($records), $records);

        $statement = $this->createStub(Statement::class);
        $statement
            ->method('execute')
            ->willReturnCallback(
                static function (int $sorting, int $id) use (&$records): void {
                    $records[$id] = $sorting;
                },
            )
        ;

        $database = $this->createStub(Database::class);
        $database
            ->method('fieldExists')
            ->willReturnCallback(static fn (string $field) => 'sorting' === $field)
        ;
        $database
            ->method('execute')
            ->willReturn(new DatabaseResult($rows, ''))
        ;
        $database
            ->method('prepare')
            ->willReturn($statement)
        ;

        new \ReflectionProperty(Database::class, 'objInstance')->setValue(null, $database);

        $dc = new \ReflectionClass(DC_Table::class)->newInstanceWithoutConstructor();
        new \ReflectionProperty($dc, 'strTable')->setValue($dc, 'tl_test');
        new \ReflectionProperty($dc, 'intId')->setValue($dc, $id);
        new \ReflectionProperty($dc, 'root')->setValue($dc, $root);
        new \ReflectionMethod(DC_Table::class, 'getNewPosition')->invoke($dc, 'cut', $pid, $mode);

        $set = new \ReflectionProperty($dc, 'set')->getValue($dc);
        $this->assertSame(['sorting'], array_keys($set));

        // The order must not change before the record itself has been moved
        asort($records);
        $this->assertSame(array_column($rows, 'id'), array_keys($records));

        $records[$id] = $set['sorting'];

        asort($records);

        $this->assertSame($expected, array_keys($records));
        $this->assertCount(\count($records), array_unique($records));
    }

    public static function provideListPositions(): iterable
    {
        $records = [1 => 128, 2 => 256, 3 => 384, 4 => 512];

        yield 'after a record' => [$records, 1, 3, DataContainer::PASTE_AFTER, null, [2, 3, 1, 4]];
        yield 'after the last record' => [$records, 1, 4, DataContainer::PASTE_AFTER, null, [2, 3, 4, 1]];
        yield 'after itself' => [$records, 2, 2, DataContainer::PASTE_AFTER, null, [1, 2, 3, 4]];
        yield 'to the top' => [$records, 3, 0, DataContainer::PASTE_INTO, null, [3, 1, 2, 4]];
        yield 'to the top of the second page' => [$records, 4, 0, DataContainer::PASTE_INTO, '2,2', [1, 2, 4, 3]];
        yield 'to the end' => [$records, 1, 0, DataContainer::PASTE_INTO_APPEND, null, [2, 3, 4, 1]];
        yield 'to the top of the second page with a restricted root' => [$records, 4, 0, DataContainer::PASTE_INTO, '1,1', [1, 2, 4, 3], [2, 3, 4]];
        yield 'after a record on the second page' => [$records, 1, 3, DataContainer::PASTE_AFTER, '2,2', [2, 3, 1, 4]];
        yield 'after the highest possible value' => [[1 => 128, 2 => 4294967295], 1, 2, DataContainer::PASTE_AFTER, null, [2, 1]];
        yield 'without a gap' => [[1 => 1, 2 => 2, 3 => 3, 4 => 4], 4, 1, DataContainer::PASTE_AFTER, null, [1, 4, 2, 3]];
        yield 'without a sorting value' => [[1 => 0, 2 => 0, 3 => 0, 4 => 0], 1, 2, DataContainer::PASTE_AFTER, null, [2, 1, 3, 4]];
    }

    #[DataProvider('getPalette')]
    public function testGetPalette(array $dca, array $row, string $expected): void
    {
        $result = $this->createMock(Result::class);
        $result
            ->expects($this->once())
            ->method('iterateAssociative')
            ->willReturn(new \ArrayObject([$row]))
        ;

        $connection = $this->createMock(Connection::class);
        $connection
            ->expects($this->once())
            ->method('executeQuery')
            ->with('SELECT * FROM tl_test WHERE id IN (?)', [[1]])
            ->willReturn($result)
        ;

        $security = $this->createMock(Security::class);
        $security
            ->expects($this->once())
            ->method('isGranted')
            ->willReturn(true)
        ;

        $virtualFieldsHandler = $this->createMock(VirtualFieldsHandler::class);
        $virtualFieldsHandler
            ->expects($this->once())
            ->method('expandFields')
            ->willReturnCallback(
                static fn (array $record) => $record,
            )
        ;

        $container = $this->getContainerWithContaoConfiguration();
        $container->set('database_connection', $connection);
        $container->set('security.helper', $security);
        $container->set('contao.data_container.virtual_fields_handler', $virtualFieldsHandler);

        System::setContainer($container);

        $reflection = new \ReflectionClass(DC_Table::class);
        $dataContainer = $reflection->newInstanceWithoutConstructor();

        $id = $reflection->getProperty('intId');
        $id->setValue($dataContainer, 1);

        $table = $reflection->getProperty('strTable');
        $table->setValue($dataContainer, 'tl_test');

        $GLOBALS['TL_DCA']['tl_test'] = $dca;

        $this->assertSame($expected, $dataContainer->getPalette());
    }

    #[DataProvider('provideUndoFailures')]
    public function testUndoTransaction(string|null $failure): void
    {
        $operations = [];
        $database = $this->createStub(Database::class);

        $statement = $this->createMock(Statement::class);
        $statement
            ->method('set')
            ->willReturnSelf()
        ;
        $statement
            ->expects($this->exactly(null === $failure || 'delete' === $failure ? 1 : 0))
            ->method('limit')
            ->willReturnSelf()
        ;
        $statement
            ->expects($this->exactly('insert' === $failure ? 1 : 2))
            ->method('__get')
            ->with('affectedRows')
            ->willReturnOnConsecutiveCalls(1, 'no affected rows' === $failure ? 0 : 1)
        ;

        $executions = 0;

        $statement
            ->expects($this->exactly(null === $failure || 'delete' === $failure ? 3 : 2))
            ->method('execute')
            ->willReturnCallback(
                static function () use ($statement, $failure, &$executions): Statement {
                    if (2 === ++$executions && 'insert' === $failure) {
                        throw new \RuntimeException('Insert failed.');
                    }

                    if (3 === $executions && 'delete' === $failure) {
                        throw new \RuntimeException('Delete failed.');
                    }

                    return $statement;
                },
            )
        ;

        foreach (['beginTransaction', 'commitTransaction', 'rollbackTransaction'] as $method) {
            $database
                ->method($method)
                ->willReturnCallback(
                    static function () use (&$operations, $method): void {
                        $operations[] = $method;
                    },
                )
            ;
        }

        $database
            ->method('getFieldNames')
            ->willReturn(['id'])
        ;
        $database
            ->method('prepare')
            ->willReturnCallback(
                static function (string $query) use ($statement, &$operations): Statement {
                    $operations[] = $query;

                    return $statement;
                },
            )
        ;

        $property = new \ReflectionProperty(Database::class, 'objInstance');
        $property->setValue(null, $database);

        $session = $this->mockSession();
        $this->assertInstanceOf(FlashBagAwareSessionInterface::class, $session);

        $request = new Request();
        $request->attributes->set('_scope', 'backend');
        $request->setSession($session);

        $requestStack = new RequestStack();
        $requestStack->push($request);

        $logger = $this->createMock(LoggerInterface::class);
        $logger
            ->expects(null === $failure ? $this->once() : $this->never())
            ->method('info')
        ;
        $logger
            ->expects(null === $failure ? $this->never() : $this->once())
            ->method('error')
        ;

        $container = $this->getContainerWithContaoConfiguration();
        $container->set('request_stack', $requestStack);
        $container->set('contao.routing.scope_matcher', $this->mockScopeMatcher());
        $container->set('monolog.logger.contao.general', $logger);
        $container->set('monolog.logger.contao.error', $logger);

        System::setContainer($container);

        $GLOBALS['TL_LANG']['ERR']['undoNotRestored'] = 'Restore failed.';

        $GLOBALS['TL_DCA']['tl_undo_test']['config']['onundo_callback'] = [
            static function (string $table, array $row) use ($failure): void {
                if ('callback' === $failure && 2 === $row['id']) {
                    throw new \Error('Callback failed.');
                }
            },
        ];

        $driver = new class extends DC_Table {
            public function __construct()
            {
                $this->strTable = 'tl_undo';
                $this->intId = 1;
            }

            /**
             * @phpstan-ignore return.unusedType
             */
            public function getCurrentRecord(int|string|null $id = null, string|null $table = null): array|null
            {
                return ['query' => 'DELETE FROM tl_undo_test', 'data' => serialize(['tl_undo_test' => [['id' => 1], ['id' => 2]]])];
            }

            public static function loadDataContainer($strTable): void
            {
            }

            public static function getReferer($blnEncodeAmpersands = false, $strTable = null, $intLevel = 1): string
            {
                return '/contao?do=undo';
            }

            public static function redirect($strLocation, $intStatus = 303): never
            {
                throw new ResponseException(new RedirectResponse($strLocation, $intStatus));
            }

            public function invalidateCacheTags(): void
            {
            }
        };

        try {
            $driver->undo();

            $this->fail('Undo must redirect back to the list.');
        } catch (ResponseException $exception) {
            $this->assertSame('/contao?do=undo', $exception->getResponse()->headers->get('Location'));
        }

        $expectedOperations = ['beginTransaction', 'INSERT INTO tl_undo_test %s', 'INSERT INTO tl_undo_test %s'];

        if (null === $failure || 'delete' === $failure) {
            $expectedOperations[] = 'DELETE FROM tl_undo WHERE id=?';
        }

        $expectedOperations[] = null === $failure ? 'commitTransaction' : 'rollbackTransaction';
        $this->assertSame($expectedOperations, $operations);
        $this->assertSame(null === $failure ? [] : ['Restore failed.'], $session->getFlashBag()->get('contao.BE.error'));
    }

    #[DataProvider('provideClipboardActions')]
    public function testEmptiesTheClipboardUnlessItIsKept(string $action, bool $keep): void
    {
        $database = $this->createStub(Database::class);
        $database
            ->method('getFieldNames')
            ->willReturn(['id', 'pid'])
        ;
        $database
            ->method('fieldExists')
            ->willReturn(false)
        ;

        $property = new \ReflectionProperty(Database::class, 'objInstance');
        $property->setValue(null, $database);

        $clipboard = ['tl_clipboard_test' => ['id' => [2, 3], 'mode' => 'copyAll', 'keep' => $keep]];

        $session = $this->mockSession();
        $session->set('CLIPBOARD', $clipboard);

        $request = new Request(['pid' => '1', 'mode' => '1']);
        $request->setSession($session);

        $requestStack = new RequestStack();
        $requestStack->push($request);

        $security = $this->createMock(Security::class);
        $security
            ->expects($this->once())
            ->method('isGranted')
            ->willReturn(false)
        ;

        $container = $this->getContainerWithContaoConfiguration();
        $container->set('database_connection', $this->createStub(Connection::class));
        $container->set('request_stack', $requestStack);
        $container->set('security.helper', $security);

        System::setContainer($container);

        $GLOBALS['TL_DCA']['tl_clipboard_test'] = ['config' => [], 'fields' => []];
        $GLOBALS['TL_LANG']['MSC'] = ['foo' => 'bar'];

        $driver = new class extends DC_Table {
            public function __construct()
            {
                $this->strTable = 'tl_clipboard_test';
                $this->intId = 1;
            }

            public function getCurrentRecord(int|string|null $id = null, string|null $table = null): array
            {
                return ['id' => 1, 'pid' => 1];
            }

            protected function getNewPosition($mode, $pid = null, $insertMode = self::PASTE_AFTER): void
            {
                $this->set['pid'] = (int) $pid;
            }
        };

        try {
            $driver->{$action}();

            $this->fail('The denied access must stop the action before the record is written.');
        } catch (AccessDeniedException) {
        }

        $this->assertSame($keep ? $clipboard : ['tl_clipboard_test' => []], $session->get('CLIPBOARD'));
    }

    public static function provideClipboardActions(): iterable
    {
        yield 'create with the clipboard of "copy multiple"' => ['create', true];
        yield 'create with a regular clipboard' => ['create', false];
        yield 'cut with the clipboard of "copy multiple"' => ['cut', true];
        yield 'cut with a regular clipboard' => ['cut', false];
    }

    public static function provideUndoFailures(): iterable
    {
        yield 'success' => [null];
        yield 'insert failure' => ['insert'];
        yield 'callback failure' => ['callback'];
        yield 'no affected rows' => ['no affected rows'];
        yield 'delete failure' => ['delete'];
    }

    public static function getPalette(): iterable
    {
        yield [
            [
                'palettes' => [
                    '__selector__' => ['fieldA', 'fieldB', 'fieldC'],
                    'default' => 'paletteDefault',
                    'valueA' => 'paletteA',
                    'valueAvalueC' => 'paletteAC',
                ],
                'fields' => [
                    'fieldA' => ['inputType' => 'text'],
                    'fieldB' => ['inputType' => 'text'],
                    'fieldC' => ['inputType' => 'text'],
                ],
            ],
            [
                'id' => 1,
                'fieldA' => 'valueA',
                'fieldB' => null,
                'fieldC' => 'valueC',
            ],
            'paletteAC',
        ];
    }

    #[DataProvider('provideTreeLimits')]
    public function testSelectionRespectsTheApiTreeLimit(bool $api, int|null $configuredLimit, int $expected): void
    {
        $dca = $GLOBALS['TL_DCA'] ?? null;
        $config = $GLOBALS['TL_CONFIG'] ?? null;

        $request = Request::create('/contao?act=select');

        $container = new ContainerBuilder();
        $container->set('request_stack', new RequestStack([$request]));

        System::setContainer($container);

        $GLOBALS['TL_CONFIG']['maxResultsPerPage'] = 2;
        $GLOBALS['TL_DCA']['tl_test']['list']['sorting']['treeRecordLimit'] = $configuredLimit;

        $dc = new class($api) extends DC_Table {
            public function __construct(bool $api)
            {
                $this->strTable = 'tl_test';

                $this->setApiMode($api);
            }

            public function renderNextRecord(): bool
            {
                if (!$this->canRenderTreeRecord()) {
                    return false;
                }

                $this->countTreeRecord();

                return true;
            }
        };

        try {
            $rendered = 0;

            for ($i = 0; $i < 5; ++$i) {
                $rendered += (int) $dc->renderNextRecord();
            }

            $this->assertSame($expected, $rendered);
        } finally {
            $this->restoreGlobals($dca, $config);
            $this->resetStaticProperties([Input::class, System::class]);
        }
    }

    public static function provideTreeLimits(): iterable
    {
        yield 'API uses the DCA limit' => [true, 3, 3];
        yield 'API uses the configured fallback' => [true, null, 2];
        yield 'API respects an explicitly unlimited tree' => [true, 0, 5];
        yield 'backend selection remains unlimited' => [false, 3, 5];
    }

    #[DataProvider('provideSortingChoices')]
    public function testApiSortingUsesTheBackendOrder(string|null $sort, int $flag, array $expected): void
    {
        $dc = $this->createSortingDataContainer($sort);
        $GLOBALS['TL_DCA']['tl_test']['fields']['title']['flag'] = $flag;

        $dc->showAll();

        $this->assertSame($expected, new \ReflectionProperty($dc, 'orderBy')->getValue($dc));
    }

    public static function provideSortingChoices(): iterable
    {
        yield 'default leaves callbacks intact' => [null, DataContainer::SORT_BOTH, ['callback DESC']];
        yield 'ascending choice' => ['title ASC', DataContainer::SORT_BOTH, ['title ASC', 'alias', 'id']];
        yield 'descending choice' => ['title DESC', DataContainer::SORT_BOTH, ['title DESC', 'alias', 'id']];
        yield 'implicit ascending' => ['title', DataContainer::SORT_ASC, ['title', 'alias', 'id']];
        yield 'implicit descending' => ['title', DataContainer::SORT_DESC, ['title', 'alias', 'id']];
        yield 'date descending' => ['title', DataContainer::SORT_DAY_DESC, ['title', 'alias', 'id']];
    }

    public function testApiSortingIgnoresThePanelLayout(): void
    {
        $dc = $this->createSortingDataContainer('title DESC');
        $GLOBALS['TL_DCA']['tl_test']['list']['sorting']['panelLayout'] = 'search,limit';

        $dc->showAll();

        $this->assertSame(['title DESC', 'alias', 'id'], new \ReflectionProperty($dc, 'orderBy')->getValue($dc));
    }

    #[DataProvider('provideUnavailableSorting')]
    public function testApiRejectsUnavailableSorting(string $sort, array $sorting, int $flag): void
    {
        $dc = $this->createSortingDataContainer($sort);

        $GLOBALS['TL_DCA']['tl_test']['list']['sorting'] = $sorting;
        $GLOBALS['TL_DCA']['tl_test']['fields']['title']['flag'] = $flag;

        $this->expectException(UnprocessableEntityHttpException::class);

        $dc->showAll();
    }

    public function testApiRejectsSortingWithoutSortingFields(): void
    {
        $dc = $this->createSortingDataContainer('title');
        $GLOBALS['TL_DCA']['tl_test']['fields']['title']['sorting'] = false;

        $this->expectException(UnprocessableEntityHttpException::class);
        $this->expectExceptionMessage('Sorting is not available in this data container.');

        $dc->showAll();
    }

    public static function provideUnavailableSorting(): iterable
    {
        $sorting = ['mode' => DataContainer::MODE_SORTABLE, 'panelLayout' => 'sort'];

        yield 'unknown field' => ['password', $sorting, DataContainer::SORT_BOTH];
        yield 'SQL expression' => ['title DESC, id', $sorting, DataContainer::SORT_BOTH];
        yield 'unavailable direction' => ['title DESC', $sorting, DataContainer::SORT_ASC];
        yield 'direction required' => ['title', $sorting, DataContainer::SORT_BOTH];
        yield 'fixed sorting' => ['title ASC', ['mode' => DataContainer::MODE_SORTED, 'panelLayout' => 'sort'], DataContainer::SORT_BOTH];
        yield 'tree' => ['title ASC', ['mode' => DataContainer::MODE_TREE, 'panelLayout' => 'sort'], DataContainer::SORT_BOTH];
    }

    public function testApiSortingSupportsTheParentView(): void
    {
        $dc = $this->createSortingDataContainer('title DESC');
        $GLOBALS['TL_DCA']['tl_test']['list']['sorting']['mode'] = DataContainer::MODE_PARENT;

        $dc->showAll();

        $this->assertSame(['title DESC', 'alias', 'id'], new \ReflectionProperty($dc, 'orderBy')->getValue($dc));
    }

    public function testApiPaginationDoesNotReadTheBackendSession(): void
    {
        $dc = $this->createSortingDataContainer(null);
        $method = new \ReflectionMethod($dc, 'paginationMenu');

        $this->assertSame('', $method->invoke($dc));
    }

    #[DataProvider('provideApiTreeLimits')]
    public function testApiTreeRejectsPagesBeyondTheTreeLimit(array $fields, array $panel, string $message): void
    {
        $dc = $this->createLimitedTreeDataContainer([1, 2, 3], true, $fields, $panel);
        $dc->setLimit(2, 3);

        $this->expectException(UnprocessableEntityHttpException::class);
        $this->expectExceptionMessage($message);

        $dc->showAll();
    }

    public static function provideApiTreeLimits(): iterable
    {
        $fields = ['title' => ['search' => true], 'type' => ['filter' => true]];

        yield 'search and filter fields' => [$fields, [], 'The tree listing is limited to 3 records. Use filter or search to find the other records.'];
        yield 'search field' => [['title' => ['search' => true]], [], 'The tree listing is limited to 3 records. Use filter or search to find the other records.'];
        yield 'no search or filter fields' => [[], [], 'The tree listing is limited to 3 records.'];
        yield 'search in the request' => [$fields, ['search' => ['tl_test' => ['field' => 'title', 'value' => 'home']]], 'The tree listing is limited to 3 records. Use a more specific filter or search to find the other records.'];
    }

    #[DataProvider('provideTreePagesWithinTheLimit')]
    public function testApiTreeReturnsPagesWithinTheTreeLimit(bool $limitReached, int $itemsPerPage, int $offset): void
    {
        $dc = $this->createLimitedTreeDataContainer([1, 2, 3], $limitReached);
        $dc->setLimit($itemsPerPage, $offset);

        $this->assertSame([1, 2, 3], $dc->showAll());
    }

    public static function provideTreePagesWithinTheLimit(): iterable
    {
        yield 'full page at the limit' => [true, 3, 0];
        yield 'partly filled last page at the limit' => [true, 2, 2];
        yield 'page beyond a smaller tree' => [false, 30, 30];
    }

    #[DataProvider('provideApiFilters')]
    public function testApiFilterAndSearchUseTheBackendQuery(array $panel, array $procedure, array $values): void
    {
        $dc = $this->createPanelDataContainer($panel);

        $this->assertSame([], $dc->showAll());
        $this->assertSame($procedure, new \ReflectionProperty($dc, 'procedure')->getValue($dc));
        $this->assertSame($values, new \ReflectionProperty($dc, 'values')->getValue($dc));
    }

    public static function provideApiFilters(): iterable
    {
        $search = 'LOWER(CAST(`title` AS CHAR))  REGEXP LOWER(?)';
        $month = [(int) date('n', 1714521600), (int) date('Y', 1714521600)];

        yield 'search' => [['search' => ['tl_test' => ['field' => 'title', 'value' => 'contao']]], [' '.$search], ['contao']];
        yield 'invalid regular expression' => [['search' => ['tl_test' => ['field' => 'title', 'value' => 'a(b']]], [' '.$search], ['a\\(b']];
        yield 'filter' => [['filter' => ['tl_test' => ['type' => 'text']]], ['`type`=?'], ['text']];
        yield 'multiple choice filter' => [['filter' => ['tl_test' => ['groups' => '3']]], ['`groups` LIKE ?'], ['%"3"%']];
        yield 'multiple choice filter with wildcards' => [['filter' => ['tl_test' => ['groups' => '1_%\\']]], ['`groups` LIKE ?'], ['%"1\\_\\%\\\\"%']];
        yield 'empty multiple choice filter' => [['filter' => ['tl_test' => ['groups' => '']]], ["(`groups` IS NULL OR `groups`='' OR `groups`='a:0:{}')"], []];
        yield 'date filter' => [['filter' => ['tl_test' => ['date' => '1714521600']]], ['`date` BETWEEN ? AND ?'], [mktime(0, 0, 0, $month[0], 1, $month[1]), mktime(23, 59, 59, $month[0], (int) date('t', 1714521600), $month[1])]];
        yield 'empty date filter' => [['filter' => ['tl_test' => ['date' => '']]], ["`date`=''"], []];

        yield 'search and filters' => [
            ['search' => ['tl_test' => ['field' => 'title', 'value' => 'contao']], 'filter' => ['tl_test' => ['type' => 'text', 'groups' => '3']]],
            [' '.$search, '`type`=?', '`groups` LIKE ?'],
            ['contao', 'text', '%"3"%'],
        ];
    }

    public function testApiFilterOfTheParentViewIsStoredPerParent(): void
    {
        $dc = $this->createPanelDataContainer(['filter' => ['tl_test' => ['type' => 'image'], 'tl_test_5' => ['type' => 'text']]], DataContainer::MODE_PARENT);
        $dc->showAll();

        $this->assertSame(['`type`=?'], new \ReflectionProperty($dc, 'procedure')->getValue($dc));
        $this->assertSame(['text'], new \ReflectionProperty($dc, 'values')->getValue($dc));
    }

    #[DataProvider('provideTreeContexts')]
    public function testApiTreeDropsTheContextParentsOnlyForAnApiFilterOrSearch(array $panel, bool $expected): void
    {
        $dc = $this->createPanelDataContainer($panel, DataContainer::MODE_TREE);
        $GLOBALS['TL_DCA']['tl_test']['list']['sorting']['filter'] = [['published=?', 1]];

        $this->assertSame($expected, new \ReflectionMethod($dc, 'hasApiFilterOrSearch')->invoke($dc));
    }

    public static function provideTreeContexts(): iterable
    {
        yield 'DCA filter only' => [[], false];
        yield 'empty API search' => [['search' => ['tl_test' => ['field' => 'title', 'value' => '']]], false];
        yield 'filter of another table' => [['filter' => ['tl_other' => ['type' => 'text']]], false];
        yield 'API filter' => [['filter' => ['tl_test' => ['type' => 'text']]], true];
        yield 'API search' => [['search' => ['tl_test' => ['field' => 'title', 'value' => 'home']]], true];
    }

    public function testBackendTreeKeepsTheContextParents(): void
    {
        $dc = $this->createPanelDataContainer(['filter' => ['tl_test' => ['type' => 'text']]], DataContainer::MODE_TREE);
        $dc->setApiMode(false);

        $this->assertFalse(new \ReflectionMethod($dc, 'hasApiFilterOrSearch')->invoke($dc));
    }

    #[DataProvider('provideTreeRecordCounts')]
    public function testApiTreeCountsOnlyTheMatchesTowardsTheTreeLimit(bool $contextRemoved, array $expected, bool $limitReached): void
    {
        $dc = $this->createTreeDataContainer([1 => [2, 5], 2 => [3], 3 => [4]]);
        new \ReflectionProperty(DC_Table::class, 'apiTreeContextRemoved')->setValue($dc, $contextRemoved);

        new \ReflectionMethod($dc, 'generateTree')->invoke($dc, 'tl_test', 1, [], false, -16, false, false, false, false, [4, 5]);

        $this->assertSame($expected, new \ReflectionProperty($dc, 'current')->getValue($dc));
        $this->assertSame($limitReached, new \ReflectionProperty($dc, 'treeRecordLimitReached')->getValue($dc));
    }

    public static function provideTreeRecordCounts(): iterable
    {
        yield 'API filter or search' => [true, [1, 2, 3, 4, 5], false];
        yield 'unfiltered tree' => [false, [1, 2], true];
    }

    #[DataProvider('provideTreeLimitEnds')]
    public function testApiTreeReportsTheLimitOnlyIfAnotherReadableRecordFollows(bool $contextRemoved, array $found, array $unreadable): void
    {
        $dc = $this->createTreeDataContainer([1 => [2, 3]], unreadable: $unreadable);
        new \ReflectionProperty(DC_Table::class, 'apiTreeContextRemoved')->setValue($dc, $contextRemoved);

        new \ReflectionMethod($dc, 'generateTree')->invoke($dc, 'tl_test', 1, [], false, -16, false, false, false, false, $found);

        $this->assertFalse(new \ReflectionProperty($dc, 'treeRecordLimitReached')->getValue($dc));
    }

    public static function provideTreeLimitEnds(): iterable
    {
        yield 'unreadable record after the last match' => [false, [], [3]];
        yield 'other record after the last match' => [true, [1, 2], []];
    }

    #[DataProvider('provideExtendedTrees')]
    public function testApiExtendedTreeCountsOnlyTheChildRecordsTowardsTheTreeLimit(array $articles, array $expected, bool $limitReached): void
    {
        $dc = $this->createTreeDataContainer([1 => [2], 2 => [3], 3 => [4]], DataContainer::MODE_TREE_EXTENDED, $articles);

        new \ReflectionMethod($dc, 'generateTree')->invoke($dc, 'tl_page', 1, [], false, -16, false, false, false, false, []);

        $this->assertSame($expected, new \ReflectionProperty($dc, 'current')->getValue($dc));
        $this->assertSame($limitReached, new \ReflectionProperty($dc, 'treeRecordLimitReached')->getValue($dc));
    }

    public static function provideExtendedTrees(): iterable
    {
        yield 'deep match' => [[4 => [10]], [10], false];
        yield 'deep matches within the limit' => [[4 => [10, 11]], [10, 11], false];
        yield 'deep matches beyond the limit' => [[2 => [10], 4 => [11, 12]], [10, 11], true];
    }

    #[DataProvider('provideUnavailableFilters')]
    public function testApiRejectsUnavailableFiltersAndSearches(array $panel, bool $searchable, string $message): void
    {
        $dc = $this->createPanelDataContainer($panel, searchable: $searchable);

        $this->expectException(UnprocessableEntityHttpException::class);
        $this->expectExceptionMessage($message);

        $dc->showAll();
    }

    public static function provideUnavailableFilters(): iterable
    {
        yield 'unknown filter' => [['filter' => ['tl_test' => ['password' => 'x']]], true, 'The requested filter "password" is not available in this data container.'];
        yield 'search field as filter' => [['filter' => ['tl_test' => ['title' => 'x']]], true, 'The requested filter "title" is not available in this data container.'];
        yield 'unknown search field' => [['search' => ['tl_test' => ['field' => 'password', 'value' => 'x']]], true, 'The requested search field "password" is not available in this data container.'];
        yield 'no search fields' => [['search' => ['tl_test' => ['field' => 'id', 'value' => '1']]], false, 'Searching is not available in this data container.'];
    }

    private function createPanelDataContainer(array $panel, int $mode = DataContainer::MODE_SORTABLE, bool $searchable = true): DC_Table
    {
        $bag = new ArrayAttributeBag('_contao_be_attributes');
        $bag->setName('contao_backend');

        $session = new Session(new MockArraySessionStorage());
        $session->registerBag($bag);
        $session->start();

        $bag->replace($panel);

        $request = new Request();
        $request->setSession($session);

        $connection = $this->createStub(Connection::class);
        $connection
            ->method('quoteSingleIdentifier')
            ->willReturnCallback(static fn (string $identifier): string => '`'.$identifier.'`')
        ;

        $container = $this->getContainerWithContaoConfiguration();
        $container->set('request_stack', new RequestStack([$request]));
        $container->set('database_connection', $connection);
        $container->set('contao.routing.page_finder', $this->createStub(PageFinder::class));

        System::setContainer($container);

        $statement = $this->createStub(Statement::class);
        $statement
            ->method('execute')
            ->willReturnCallback(
                static function (string $value) use ($statement): Statement {
                    if ('a(b' === $value) {
                        throw new DriverException(PdoException::new(new \PDOException('Invalid regular expression.')), null);
                    }

                    return $statement;
                },
            )
        ;

        $database = $this->createStub(Database::class);
        $database
            ->method('prepare')
            ->willReturn($statement)
        ;

        new \ReflectionProperty(Database::class, 'objInstance')->setValue(null, $database);

        $extractor = new \ReflectionClass(DcaExtractor::class)->newInstanceWithoutConstructor();
        new \ReflectionProperty(DcaExtractor::class, 'arrInstances')->setValue(null, ['tl_test' => $extractor]);

        $GLOBALS['TL_DCA']['tl_test'] = [
            'list' => ['sorting' => ['mode' => $mode]],
            'fields' => [
                'title' => ['search' => $searchable],
                'type' => ['filter' => true],
                'second' => ['filter' => 2],
                'groups' => ['filter' => true, 'eval' => ['multiple' => true]],
                'date' => ['filter' => true, 'flag' => DataContainer::SORT_MONTH_DESC],
                'password' => [],
            ],
        ];

        return new class extends DC_Table {
            public function __construct()
            {
                $this->strTable = 'tl_test';
                $this->intCurrentPid = 5;

                $this->setApiMode();
            }

            protected function reviseTable(): void
            {
            }

            protected function listView(): string
            {
                return '';
            }

            protected function parentView(): string
            {
                return '';
            }
        };
    }

    private function createSortingDataContainer(string|null $sort): DC_Table
    {
        $request = Request::create('/contao');

        $bag = new ArrayAttributeBag('_contao_be_attributes');
        $bag->setName('contao_backend');

        $session = new Session(new MockArraySessionStorage());
        $session->registerBag($bag);
        $session->start();

        if (null !== $sort) {
            $bag->set('sorting', ['tl_test' => $sort]);
        }

        $request->setSession($session);

        $stack = new RequestStack();
        $stack->push($request);

        $container = $this->getContainerWithContaoConfiguration();
        $container->set('request_stack', $stack);

        System::setContainer($container);

        $GLOBALS['TL_DCA']['tl_test'] = [
            'list' => ['sorting' => ['mode' => DataContainer::MODE_SORTABLE, 'panelLayout' => 'sort', 'fields' => ['title', 'alias', 'id']]],
            'fields' => ['title' => ['sorting' => true, 'flag' => DataContainer::SORT_BOTH]],
        ];

        return new class extends DC_Table {
            public function __construct()
            {
                $this->strTable = 'tl_test';
                $this->orderBy = ['callback DESC'];

                $this->setApiMode();
            }

            protected function reviseTable(): void
            {
            }

            protected function panel(): string
            {
                return '';
            }

            protected function listView(): string
            {
                return '';
            }

            protected function parentView(): string
            {
                return '';
            }
        };
    }

    private function createLimitedTreeDataContainer(array $current, bool $limitReached, array $fields = [], array $panel = []): DC_Table
    {
        $this->createSortingDataContainer(null);
        System::getContainer()->get('request_stack')->getSession()->getBag('contao_backend')->replace($panel);

        $GLOBALS['TL_DCA']['tl_test']['list']['sorting'] = ['mode' => DataContainer::MODE_TREE, 'panelLayout' => 'sort', 'treeRecordLimit' => 3];
        $GLOBALS['TL_DCA']['tl_test']['fields'] = $fields;

        return new class($current, $limitReached) extends DC_Table {
            public function __construct(
                private readonly array $ids,
                private readonly bool $limitReached,
            ) {
                $this->strTable = 'tl_test';
                $this->treeView = true;

                $this->setApiMode();
            }

            protected function reviseTable(): void
            {
            }

            protected function panel(): string
            {
                return '';
            }

            protected function searchMenu(): string
            {
                return '';
            }

            protected function filterMenu($intFilterPanel): string
            {
                return '';
            }

            protected function treeView(): string
            {
                $this->current = $this->ids;
                $this->treeRecordCount = \count($this->ids);
                $this->treeRecordLimitReached = $this->limitReached;

                return '';
            }
        };
    }

    private function createTreeDataContainer(array $children, int $mode = DataContainer::MODE_TREE, array $articles = [], array $unreadable = []): DC_Table
    {
        $this->createSortingDataContainer(null);

        $hierarchy = $this->createStub(Hierarchy::class);
        $hierarchy
            ->method('getChildRows')
            ->willReturnCallback(
                static function (array $parentIds) use ($children): array {
                    $rows = [];

                    foreach ($parentIds as $pid) {
                        foreach ($children[$pid] ?? [] as $id) {
                            $rows[] = ['id' => $id, 'pid' => $pid];
                        }
                    }

                    return $rows;
                },
            )
        ;

        System::getContainer()->set('contao.doctrine.dbal.hierarchy', $hierarchy);
        System::getContainer()->set('contao.csrf.token_manager', $this->createStub(ContaoCsrfTokenManager::class));

        $database = $this->createStub(Database::class);
        $database
            ->method('prepare')
            ->willReturnCallback(
                function (string $query) use ($articles): Statement {
                    $statement = $this->createStub(Statement::class);
                    $statement
                        ->method('execute')
                        ->willReturnCallback(
                            static fn (int $pid): DatabaseResult => new DatabaseResult(str_contains($query, 'pid=?') ? array_map(static fn (int $id): array => ['id' => $id, 'pid' => $pid], $articles[$pid] ?? []) : [], $query),
                        )
                    ;

                    return $statement;
                },
            )
        ;

        new \ReflectionProperty(Database::class, 'objInstance')->setValue(null, $database);

        $GLOBALS['TL_DCA']['tl_test']['list']['sorting'] = ['mode' => $mode, 'treeRecordLimit' => 2];

        $pids = [];

        foreach ($articles as $pid => $ids) {
            $pids += array_fill_keys($ids, $pid);
        }

        return new class($pids, $unreadable) extends DC_Table {
            public function __construct(
                private readonly array $pids,
                private readonly array $unreadable,
            ) {
                $this->strTable = 'tl_test';
                $this->visibleRootTrails = [1, 2, 3, 4, 5];

                $this->setApiMode();
            }

            public function getCurrentRecord(int|string|null $id = null, string|null $table = null): array
            {
                if (\in_array($id, $this->unreadable, true)) {
                    throw new AccessDeniedException();
                }

                return ['id' => $id, 'pid' => $this->pids[$id] ?? 0];
            }

            protected static function preloadCurrentRecords(array $ids, string $table): void
            {
            }
        };
    }

    private function restoreGlobals(array|null $dca, array|null $config): void
    {
        unset($GLOBALS['TL_DCA'], $GLOBALS['TL_CONFIG']);

        if (null !== $dca) {
            $GLOBALS['TL_DCA'] = $dca;
        }

        if (null !== $config) {
            $GLOBALS['TL_CONFIG'] = $config;
        }
    }
}
