<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Pagination;

use Contao\CoreBundle\Exception\PageOutOfRangeException;
use Contao\CoreBundle\Pagination\Pagination;
use Contao\CoreBundle\Pagination\PaginationConfig;
use Contao\CoreBundle\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

class PaginationTest extends TestCase
{
    #[DataProvider('unsafeRequestTargets')]
    public function testEncodesRequestPathsWithoutContaoScope(string $target, string $expected): void
    {
        $request = new Request(server: ['REQUEST_URI' => $target, 'HTTP_HOST' => 'localhost', 'SERVER_PORT' => 80]);
        $pagination = new Pagination((new PaginationConfig('page', 100, 10))->withRequest($request));

        $this->assertSame($expected.'?page=2', $pagination->getUrlForPage(2));
    }

    public static function unsafeRequestTargets(): iterable
    {
        yield ['//example.com/path', '/.//example.com/path'];
        yield ['foo:javascript:x', '/javascript:x'];
        yield ['foo:https://evil.example.com/', '/https://evil.example.com/'];
        yield ['example.com', '/example.com'];
        yield ['%2F', '/%2F'];
    }

    public function testCreatesPagination(): void
    {
        $request = Request::create('/foobar?page=2&lorem=ipsum');

        $pagination = new Pagination((new PaginationConfig('page', 100, 5))->withRequest($request)->withPageRange(10));

        $this->assertSame(2, $pagination->getCurrent());
        $this->assertSame(20, $pagination->getPageCount());
        $this->assertSame(100, $pagination->getTotal());
        $this->assertNull($pagination->getFirst());
        $this->assertSame(20, $pagination->getLast());
        $this->assertSame(1, $pagination->getPrevious());
        $this->assertSame(3, $pagination->getNext());
        $this->assertSame(range(6, 10), $pagination->getItemsForPage(range(1, 100)));
        $this->assertSame(range(1, 10), $pagination->getPages());
        $this->assertSame('page', $pagination->getQueryParameterName());
        $this->assertSame(5, $pagination->getPerPage());
        $this->assertSame('/foobar?page=3&lorem=ipsum', $pagination->getUrlForPage(3));
    }

    public function testThrowsOutOfRangeException(): void
    {
        $this->expectException(PageOutOfRangeException::class);

        $request = Request::create('/foobar?page=20');

        new Pagination((new PaginationConfig('page', 10, 5))->withRequest($request));
    }

    public function testDoesNotThrowOutOfRangeException(): void
    {
        $request = Request::create('/foobar?page=20');

        $pagination = new Pagination((new PaginationConfig('page', 10, 5))->withRequest($request)->withIgnoreOutOfBounds());

        $this->assertSame(2, $pagination->getCurrent());
    }

    public function testDoesNotShowFirstLastPrevNext(): void
    {
        $pagination = new Pagination((new PaginationConfig('page', 10, 5))->withPageRange(10));

        $this->assertNull($pagination->getFirst());
        $this->assertNull($pagination->getPrevious());

        $request = Request::create('/foobar?page=2');

        $pagination = new Pagination((new PaginationConfig('page', 10, 5))->withRequest($request)->withPageRange(10));

        $this->assertNull($pagination->getNext());
        $this->assertNull($pagination->getLast());
    }

    public function testUsesForcedCurrentPage(): void
    {
        $request = Request::create('/foobar?page=2');

        $config = (new PaginationConfig('page', 100, 5))
            ->withRequest($request)
            ->withPageRange(10)
            ->withCurrentPage(3)
        ;

        $pagination = new Pagination($config);

        $this->assertSame(3, $pagination->getCurrent());
        $this->assertSame(2, $pagination->getPrevious());
        $this->assertSame(4, $pagination->getNext());
        $this->assertSame('/foobar?page=4', $pagination->getUrlForPage(4));
    }
}
