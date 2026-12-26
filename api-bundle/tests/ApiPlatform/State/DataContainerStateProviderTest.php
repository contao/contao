<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\ApiBundle\Tests\ApiPlatform\State;

use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\State\Pagination\Pagination;
use ApiPlatform\State\Provider\ReadProvider;
use Contao\ApiBundle\ApiPlatform\State\DataContainerStateProvider;
use Contao\ApiBundle\DataContainer\DataContainerContext;
use Contao\ApiBundle\DataContainer\PartialDataContainerPage;
use Contao\ApiBundle\DataContainer\TableDataContainerRecords;
use Contao\ApiBundle\Dto\DataContainerRecord;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class DataContainerStateProviderTest extends TestCase
{
    public function testReadsExistingRecordsForItemOperations(): void
    {
        $record = new DataContainerRecord('tl_content', ['headline' => 'Existing'], 17);

        $records = $this->createMock(TableDataContainerRecords::class);
        $records
            ->expects($this->exactly(3))
            ->method('find')
            ->with('tl_content', 17)
            ->willReturn($record)
        ;

        $provider = new ReadProvider(new DataContainerStateProvider($records, new Pagination()));

        foreach ([new Get(), new Patch(), new Delete()] as $operation) {
            $operation = $operation->withRead(true)->withExtraProperties(['contao' => ['table' => 'tl_content']]);
            $this->assertSame($record, $provider->provide($operation, ['id' => 17]));
        }
    }

    public function testReturnsNotFoundForMissingRecords(): void
    {
        $records = $this->createMock(TableDataContainerRecords::class);
        $records
            ->expects($this->once())
            ->method('find')
            ->with('tl_content', 17)
            ->willReturn(null)
        ;

        $provider = new ReadProvider(new DataContainerStateProvider($records, new Pagination()));
        $operation = new Get(read: true, extraProperties: ['contao' => ['table' => 'tl_content']]);

        $this->expectException(NotFoundHttpException::class);

        $provider->provide($operation, ['id' => 17]);
    }

    public function testReturnsTheRequestedCollectionPage(): void
    {
        $page = new PartialDataContainerPage([new DataContainerRecord('tl_content', [], 17)], 2);

        $records = $this->createMock(TableDataContainerRecords::class);
        $records
            ->expects($this->once())
            ->method('list')
            ->with('tl_content', 2, $this->isInstanceOf(DataContainerContext::class), 30)
            ->willReturn($page)
        ;

        $operation = new GetCollection(extraProperties: ['contao' => ['table' => 'tl_content']]);

        $this->assertSame($page, new DataContainerStateProvider($records, new Pagination())->provide($operation, context: ['filters' => ['page' => 2]]));
    }

    public function testBuildsTheParentContextFromRouteVariables(): void
    {
        $records = $this->createMock(TableDataContainerRecords::class);
        $records
            ->expects($this->once())
            ->method('list')
            ->willReturnCallback(
                function (string $table, int $page, DataContainerContext $context): PartialDataContainerPage {
                    $this->assertSame('tl_news', $table);
                    $this->assertSame(1, $page);
                    $this->assertSame([['table' => 'tl_news_archive', 'id' => 23]], $context->getParents());

                    return new PartialDataContainerPage([], 1);
                },
            )
        ;

        $operation = new GetCollection(extraProperties: [
            'contao' => [
                'table' => 'tl_news',
                'parents' => [['table' => 'tl_news_archive', 'parameter' => 'news_archive_id']],
            ],
        ]);

        new DataContainerStateProvider($records, new Pagination())->provide($operation, ['news_archive_id' => 23]);
    }

    #[DataProvider('providePageSizes')]
    public function testUsesTheRequestedPageSizeWithinTheMaximum(array $filters, int $limit, bool $request): void
    {
        $page = new PartialDataContainerPage([], 2, $limit);

        $records = $this->createMock(TableDataContainerRecords::class);
        $records
            ->expects($this->once())
            ->method('list')
            ->with('tl_content', 2, $this->isInstanceOf(DataContainerContext::class), $limit)
            ->willReturn($page)
        ;

        $operation = new GetCollection(
            paginationClientItemsPerPage: true,
            paginationItemsPerPage: 30,
            paginationMaximumItemsPerPage: 100,
            extraProperties: ['contao' => ['table' => 'tl_content']],
        );

        $filters += ['page' => '2'];
        $context = $request ? ['request' => new Request($filters)] : ['filters' => $filters];

        $this->assertSame($page, new DataContainerStateProvider($records, new Pagination())->provide($operation, context: $context));
        $this->assertSame((float) $limit, $page->getItemsPerPage());
    }

    public static function providePageSizes(): iterable
    {
        yield 'default' => [[], 30, false];
        yield 'smaller' => [['itemsPerPage' => '10'], 10, false];
        yield 'larger' => [['itemsPerPage' => '60'], 60, true];
        yield 'maximum' => [['itemsPerPage' => '100'], 100, false];
        yield 'capped' => [['itemsPerPage' => '999'], 100, true];
    }

    #[DataProvider('provideInvalidPagination')]
    public function testRejectsInvalidPaginationBeforeListing(array $filters): void
    {
        $records = $this->createMock(TableDataContainerRecords::class);
        $records
            ->expects($this->never())
            ->method('list')
        ;

        $operation = new GetCollection(paginationClientItemsPerPage: true, paginationMaximumItemsPerPage: 100, extraProperties: ['contao' => ['table' => 'tl_content']]);
        $this->expectException(InvalidArgumentException::class);

        new DataContainerStateProvider($records, new Pagination())->provide($operation, context: ['filters' => $filters]);
    }

    public static function provideInvalidPagination(): iterable
    {
        yield [['page' => 0]];
        yield [['page' => -1]];
        yield [['itemsPerPage' => 0]];
        yield [['itemsPerPage' => -1]];
        yield [['itemsPerPage' => 'invalid']];
        yield [['page' => PHP_INT_MAX, 'itemsPerPage' => 100]];
    }

    public function testPassesTheSortingChoiceToTheDataContainer(): void
    {
        $records = $this->createMock(TableDataContainerRecords::class);
        $records
            ->expects($this->once())
            ->method('list')
            ->with('tl_content', 1, $this->isInstanceOf(DataContainerContext::class), 30, ['title DESC'])
            ->willReturn(new PartialDataContainerPage([], 1))
        ;

        $operation = new GetCollection(extraProperties: ['contao' => ['table' => 'tl_content']]);

        new DataContainerStateProvider($records, new Pagination())->provide($operation, context: ['request' => new Request(['sort' => 'title DESC'])]);
    }

    public function testRejectsMultipleSortingChoicesUntilSupported(): void
    {
        $records = $this->createMock(TableDataContainerRecords::class);
        $records
            ->expects($this->never())
            ->method('list')
        ;

        $operation = new GetCollection(extraProperties: ['contao' => ['table' => 'tl_content']]);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Exactly one sorting choice is currently supported.');

        new DataContainerStateProvider($records, new Pagination())->provide($operation, context: ['request' => new Request(['sort' => 'title DESC,alias ASC'])]);
    }

    public function testRejectsAnArraySortingChoice(): void
    {
        $records = $this->createMock(TableDataContainerRecords::class);
        $records
            ->expects($this->never())
            ->method('list')
        ;

        $operation = new GetCollection(extraProperties: ['contao' => ['table' => 'tl_content']]);
        $this->expectException(InvalidArgumentException::class);

        new DataContainerStateProvider($records, new Pagination())->provide($operation, context: ['filters' => ['sort' => ['title' => 'DESC']]]);
    }

    public function testPassesTheFilterAndSearchToTheDataContainer(): void
    {
        $records = $this->createMock(TableDataContainerRecords::class);
        $records
            ->expects($this->once())
            ->method('list')
            ->with('tl_content', 1, $this->isInstanceOf(DataContainerContext::class), 30, [], ['type' => 'text', 'invisible' => ''], ['headline' => 'contao'])
            ->willReturn(new PartialDataContainerPage([], 1))
        ;

        $operation = new GetCollection(extraProperties: ['contao' => ['table' => 'tl_content']]);
        $request = Request::create('/?filter[type]=text&filter[invisible]=&search[headline]=contao');

        new DataContainerStateProvider($records, new Pagination())->provide($operation, context: ['request' => $request]);
    }

    #[DataProvider('provideMalformedFilterAndSearch')]
    public function testRejectsAMalformedFilterOrSearch(array $query, string $message): void
    {
        $records = $this->createMock(TableDataContainerRecords::class);
        $records
            ->expects($this->never())
            ->method('list')
        ;

        $operation = new GetCollection(extraProperties: ['contao' => ['table' => 'tl_content']]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        new DataContainerStateProvider($records, new Pagination())->provide($operation, context: ['request' => new Request($query)]);
    }

    public static function provideMalformedFilterAndSearch(): iterable
    {
        $filter = 'The filter must map each field name to a single value, e.g. filter[published]=1.';
        $search = 'The search must map a field name to a value, e.g. search[headline]=contao.';

        yield 'filter without field' => [['filter' => 'text'], $filter];
        yield 'filter list' => [['filter' => ['text']], $filter];
        yield 'several values of one filter' => [['filter' => ['type' => ['text', 'image']]], $filter];
        yield 'search without field' => [['search' => 'contao'], $search];
        yield 'search list' => [['search' => ['contao']], $search];
        yield 'nested search value' => [['search' => ['headline' => ['contao']]], $search];
        yield 'empty search' => [['search' => []], 'Exactly one search field is supported.'];
        yield 'several search fields' => [['search' => ['headline' => 'contao', 'text' => 'contao']], 'Exactly one search field is supported.'];
    }

    public function testReturnsNullWhenNoContaoTableIsConfigured(): void
    {
        $records = $this->createMock(TableDataContainerRecords::class);
        $records
            ->expects($this->never())
            ->method('find')
        ;

        $this->assertNull(new DataContainerStateProvider($records, new Pagination())->provide(new Get()));
    }
}
