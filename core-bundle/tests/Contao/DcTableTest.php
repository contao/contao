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

use Contao\CoreBundle\Exception\ResponseException;
use Contao\CoreBundle\Tests\TestCase;
use Contao\Database;
use Contao\Database\Result as DatabaseResult;
use Contao\Database\Statement;
use Contao\DataContainer;
use Contao\DC_Table;
use Contao\System;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Result;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\PhpUnit\ExpectDeprecationTrait;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Attribute\AttributeBag;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

class DcTableTest extends TestCase
{
    use ExpectDeprecationTrait;

    protected function tearDown(): void
    {
        unset($GLOBALS['TL_DCA'], $GLOBALS['TL_LANG']);

        $this->resetStaticProperties([System::class, DataContainer::class, Database::class]);

        parent::tearDown();
    }

    /**
     * @group legacy
     *
     * @dataProvider getPalette
     */
    public function testGetPalette(array $dca, array $row, string $expected): void
    {
        $this->expectDeprecation('Since contao/core-bundle 5.0: Getting data from $_POST with the "Contao\Input" class has been deprecated %s.');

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

        $container = $this->getContainerWithContaoConfiguration();
        $container->set('database_connection', $connection);
        $container->set('security.helper', $security);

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

    public function testTreeViewOnlyShowsChildRecordsOfTheDynamicParentTable(): void
    {
        $this->prepareExtendedTreeWithDynamicPtable();

        $driver = $this->createExtendedTreeDriver();
        $html = (new \ReflectionMethod(DC_Table::class, 'generateTree'))->invoke($driver, 'tl_parent', 1, [], true, 0, false);

        $this->assertStringContainsString('tl_parent.1', $html);
        $this->assertStringContainsString('tl_child.10', $html);
        $this->assertStringNotContainsString('tl_child.11', $html);
    }

    public function testTreeViewSearchOnlyFindsChildRecordsOfTheDynamicParentTable(): void
    {
        $this->prepareExtendedTreeWithDynamicPtable();

        // Mark the language file of the parent table as loaded
        (new \ReflectionProperty(System::class, 'arrLanguageFiles'))->setValue(null, ['tl_parent' => ['en' => 'en']]);

        $GLOBALS['TL_LANG']['MOD']['page'] = ['Pages'];
        $GLOBALS['TL_LANG']['DCA']['new'] = ['New', 'New'];
        $GLOBALS['TL_LANG']['MSC']['noResult'] = 'No result';
        $GLOBALS['TL_DCA']['tl_child']['config']['closed'] = true;

        $foundIds = new \ArrayObject();
        $driver = $this->createExtendedTreeDriver($foundIds);
        (new \ReflectionProperty(DC_Table::class, 'root'))->setValue($driver, []);
        (new \ReflectionProperty(DC_Table::class, 'procedure'))->setValue($driver, ['published=?']);
        (new \ReflectionProperty(DC_Table::class, 'values'))->setValue($driver, [1]);

        (new \ReflectionMethod(DC_Table::class, 'treeView'))->invoke($driver);

        $this->assertSame([1], $foundIds->getArrayCopy());
    }

    /**
     * @dataProvider provideUndoFailures
     */
    public function testUndoTransaction(string|null $failure): void
    {
        $operations = [];
        $database = $this->createMock(Database::class);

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

        $GLOBALS['TL_DCA']['tl_undo_test']['config']['onundo_callback'] = [static function (string $table, array $row) use ($failure): void {
            if ('callback' === $failure && 2 === $row['id']) {
                throw new \Error('Callback failed.');
            }
        }];

        $driver = new class() extends DC_Table {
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

            public static function getReferer($blnEncodeAmpersands = false, $strTable = null)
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

    /**
     * Mocks child records that share a parent ID across different parent tables.
     */
    private function prepareExtendedTreeWithDynamicPtable(): void
    {
        $children = [
            ['id' => 10, 'pid' => 1, 'ptable' => 'tl_parent'],
            ['id' => 11, 'pid' => 1, 'ptable' => 'tl_other'],
            ['id' => 12, 'pid' => 2, 'ptable' => 'tl_other'],
        ];

        $database = $this->createMock(Database::class);
        $database
            ->method('fieldExists')
            ->willReturn(true)
        ;

        $database
            ->method('prepare')
            ->willReturnCallback(
                function (string $query) use ($children): Statement {
                    $statement = $this->createMock(Statement::class);
                    $statement
                        ->method('execute')
                        ->willReturnCallback(
                            function (mixed ...$values) use ($query, $children): DatabaseResult {
                                $rows = [];

                                if (str_contains($query, 'FROM tl_child WHERE')) {
                                    $rows = $children;

                                    if (str_contains($query, 'WHERE pid=?')) {
                                        $rows = array_filter($rows, static fn (array $row) => $row['pid'] === $values[0]);
                                    }

                                    if (str_contains($query, 'ptable=?')) {
                                        $ptable = $values[array_key_last($values)];
                                        $rows = array_filter($rows, static fn (array $row) => $row['ptable'] === $ptable);
                                    }
                                }

                                $column = str_starts_with($query, 'SELECT pid AS id') ? 'pid' : 'id';
                                $ids = array_values(array_unique(array_column($rows, $column)));

                                $result = $this->createMock(DatabaseResult::class);
                                $result
                                    ->method('__get')
                                    ->willReturn(\count($ids))
                                ;

                                $result
                                    ->method('fetchEach')
                                    ->willReturn($ids)
                                ;

                                return $result;
                            },
                        )
                    ;

                    return $statement;
                },
            )
        ;

        (new \ReflectionProperty(Database::class, 'objInstance'))->setValue(null, $database);

        $session = $this->mockSession();
        $session->registerBag(new AttributeBag('contao_backend'));

        $request = new Request();
        $request->attributes->set('_scope', 'backend');
        $request->setSession($session);

        $requestStack = new RequestStack();
        $requestStack->push($request);

        $container = $this->getContainerWithContaoConfiguration($this->getTempDir());
        $container->set('request_stack', $requestStack);
        $container->set('contao.routing.scope_matcher', $this->mockScopeMatcher());
        $container->set('security.helper', $this->createMock(Security::class));
        System::setContainer($container);

        $GLOBALS['TL_DCA']['tl_child'] = [
            'config' => ['dynamicPtable' => true],
            'list' => ['sorting' => ['mode' => DataContainer::MODE_TREE_EXTENDED]],
        ];
    }

    /**
     * @param \ArrayObject<array-key, mixed> $foundIds
     */
    private function createExtendedTreeDriver(\ArrayObject $foundIds = new \ArrayObject()): DC_Table
    {
        return new class($foundIds) extends DC_Table {
            /**
             * @param \ArrayObject<array-key, mixed> $foundIds
             */
            public function __construct(private readonly \ArrayObject $foundIds)
            {
                $this->strTable = 'tl_child';
                $this->ptable = 'tl_parent';
                $this->root = [1];
            }

            public function __destruct()
            {
            }

            /**
             * @phpstan-ignore return.unusedType
             */
            public function getCurrentRecord(int|string|null $id = null, string|null $table = null): array|null
            {
                return ['id' => $id, 'table' => $table];
            }

            public function generateRecordLabel(array $row, string|null $table = null, bool $protected = false, bool $isVisibleRootTrailPage = false): string
            {
                return $row['table'].'.'.$row['id'];
            }

            public static function loadDataContainer($strTable): void
            {
            }

            public static function loadLanguageFile($strName, $strLanguage = null, $blnNoCache = false): void
            {
            }

            public static function preloadCurrentRecords(array $ids, string $table): void
            {
            }

            protected function generateButtons($arrRow, $strTable, $arrRootIds = [], $blnCircularReference = false, $arrChildRecordIds = null, $strPrevious = null, $strNext = null)
            {
                return '';
            }

            protected function generateGlobalButtons()
            {
                return '';
            }

            protected function updateRoot(array $root, bool $isSearch = false): void
            {
                $this->foundIds->exchangeArray($root);
                $this->root = [];
            }
        };
    }
}
