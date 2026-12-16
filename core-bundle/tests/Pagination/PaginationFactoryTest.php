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

use Contao\CoreBundle\Pagination\PaginationConfig;
use Contao\CoreBundle\Pagination\PaginationFactory;
use Contao\CoreBundle\Routing\ResponseContext\HtmlHeadBag\HtmlHeadBag;
use Contao\CoreBundle\Routing\ResponseContext\ResponseContext;
use Contao\CoreBundle\Routing\ResponseContext\ResponseContextAccessor;
use Contao\CoreBundle\Tests\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

class PaginationFactoryTest extends TestCase
{
    public function testCreatesPagination(): void
    {
        $request = Request::create('/foobar?page=2');

        $requestStack = new RequestStack();
        $requestStack->push($request);

        $factory = new PaginationFactory($requestStack, new ResponseContextAccessor($requestStack));

        $pagination = $factory->create(new PaginationConfig('page', 10, 5));

        $this->assertSame(2, $pagination->getCurrent());
        $this->assertSame(2, $pagination->getPageCount());
        $this->assertSame(10, $pagination->getTotal());
    }

    public function testKeepsConfiguredPageParameterInCanonicalUri(): void
    {
        $request = Request::create('/foobar?category=news&page_n42=2&tracking=1');
        $requestStack = new RequestStack();
        $requestStack->push($request);

        $head = new HtmlHeadBag();
        $head->addKeepParamsForCanonical('category');

        $accessor = new ResponseContextAccessor($requestStack);
        $accessor->setResponseContext((new ResponseContext())->add($head));

        $factory = new PaginationFactory($requestStack, $accessor);
        $factory->create((new PaginationConfig('page_n42', 10, 5))->withRequest(Request::create('/other?page_n42=2')));

        $this->assertSame('http://localhost/foobar?category=news&page_n42=2', $head->getCanonicalUriForRequest($request));
    }
}
