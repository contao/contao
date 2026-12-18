<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Routing;

use Contao\CoreBundle\Controller\RedirectController as ContaoRedirectController;
use Contao\CoreBundle\Exception\NoRootPageFoundException;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Routing\Page\PageRegistry;
use Contao\CoreBundle\Routing\Route404Provider;
use Contao\CoreBundle\Tests\TestCase;
use Contao\Model\Collection;
use Contao\PageModel;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use Symfony\Cmf\Component\Routing\Candidates\Candidates;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Route;

class Route404ProviderTest extends TestCase
{
    #[DataProvider('provideBackendPaths')]
    public function testExcludesBackendPathsFromNotFoundRoutes(string $path): void
    {
        $framework = $this->createMock(ContaoFramework::class);
        $framework
            ->expects($this->never())
            ->method('initialize')
        ;

        $provider = new Route404Provider(
            $framework,
            $this->createStub(Candidates::class),
            $this->createStub(PageRegistry::class),
            backendRoutePrefix: '/en/admin',
        );

        $this->assertCount(0, $provider->getRouteCollectionForRequest(Request::create($path)));
    }

    public static function provideBackendPaths(): iterable
    {
        yield 'backend prefix' => ['/en/admin'];
        yield 'backend page' => ['/en/admin/unknown'];
        yield 'API endpoint' => ['/en/admin/api/unknown'];
        yield 'encoded backend prefix' => ['/en/%61dmin/api/unknown'];
    }

    public function testGetRouteByNameThrowsException(): void
    {
        $provider = new Route404Provider(
            $this->createContaoFrameworkStub(),
            $this->createStub(Candidates::class),
            $this->createStub(PageRegistry::class),
        );

        $this->expectException(RouteNotFoundException::class);

        $provider->getRouteByName('foo');
    }

    public function testGetRoutesByNamesWithValueReturnsEmptyArray(): void
    {
        $pageAdapter = $this->createAdapterMock(['findByType']);
        $pageAdapter
            ->expects($this->never())
            ->method('findByType')
        ;

        $framework = $this->createContaoFrameworkStub([PageModel::class => $pageAdapter]);

        $provider = new Route404Provider(
            $framework,
            $this->createStub(Candidates::class),
            $this->createStub(PageRegistry::class),
        );

        $result = $provider->getRoutesByNames(['foo']);

        $this->assertEmpty($result);
    }

    public function testGetRoutesByNamesWithoutValueReturnsAllRoutes(): void
    {
        $notFoundPage = $this->createClassWithPropertiesStub(PageModel::class, [
            'id' => 2,
            'type' => 'error_404',
            'urlPrefix' => '',
            'urlSuffix' => '.html',
            'rootId' => 1,
            'language' => 'en',
            'rootLanguage' => 'en',
        ]);

        $otherPage = $this->createClassWithPropertiesStub(PageModel::class, [
            'id' => 3,
            'type' => 'regular',
            'alias' => 'foo',
            'urlPrefix' => 'en',
            'urlSuffix' => '.html',
            'rootId' => 1,
            'language' => 'en',
            'rootLanguage' => 'en',
        ]);

        $pageAdapter = $this->createAdapterMock(['findAll']);
        $pageAdapter
            ->expects($this->once())
            ->method('findAll')
            ->willReturn(new Collection([$otherPage, $notFoundPage], 'tl_page'))
        ;

        $framework = $this->createContaoFrameworkStub([PageModel::class => $pageAdapter]);

        $candidates = $this->createMock(Candidates::class);
        $candidates
            ->expects($this->never())
            ->method('getCandidates')
        ;

        $pageRegistry = new PageRegistry($this->createStub(Connection::class));

        $provider = new Route404Provider(
            $framework,
            $candidates,
            $pageRegistry,
        );

        $routes = $provider->getRoutesByNames();

        $this->assertCount(2, $routes);
        $this->assertArrayHasKey('tl_page.2.error_404', $routes);
        $this->assertArrayHasKey('tl_page.3.locale', $routes);

        $route = $routes['tl_page.3.locale'];

        $this->assertInstanceOf(Route::class, $route);
        $this->assertSame(ContaoRedirectController::class.'::urlRedirectAction', $route->getDefault('_controller'));
        $this->assertSame('/en/foo{!parameters}.html', $route->getDefault('path'));
        $this->assertFalse($route->getDefault('permanent'));
    }

    public function testDoesNotCheckCandidatesForEmptyPath(): void
    {
        $pageAdapter = $this->createAdapterMock(['findByType']);
        $pageAdapter
            ->expects($this->once())
            ->method('findByType')
            ->with('error_404')
            ->willReturn(null)
        ;

        $framework = $this->createContaoFrameworkStub([PageModel::class => $pageAdapter]);
        $request = $this->mockRequestWithPath('/');

        $candidates = $this->createMock(Candidates::class);
        $candidates
            ->expects($this->never())
            ->method('getCandidates')
        ;

        $provider = new Route404Provider(
            $framework,
            $candidates,
            $this->createStub(PageRegistry::class),
        );

        $this->assertCount(0, $provider->getRouteCollectionForRequest($request));
    }

    public function testReturnsEmptyCollectionWithout404Pages(): void
    {
        $pageAdapter = $this->createAdapterMock(['findByType']);
        $pageAdapter
            ->expects($this->once())
            ->method('findByType')
            ->with('error_404')
            ->willReturn(null)
        ;

        $framework = $this->createContaoFrameworkStub([PageModel::class => $pageAdapter]);
        $request = $this->mockRequestWithPath('/contao-tools');

        $candidates = $this->createMock(Candidates::class);
        $candidates
            ->expects($this->once())
            ->method('getCandidates')
            ->with($request)
            ->willReturn([])
        ;

        $provider = new Route404Provider(
            $framework,
            $candidates,
            $this->createStub(PageRegistry::class),
        );

        $this->assertCount(0, $provider->getRouteCollectionForRequest($request));
    }

    public function testCreatesOneRouteWithoutLocale(): void
    {
        $page = $this->createClassWithPropertiesStub(PageModel::class, [
            'id' => 17,
            'rootId' => 1,
            'type' => 'error_404',
            'domain' => 'example.com',
            'rootUseSSL' => true,
            'rootLanguage' => 'en',
        ]);

        $pageAdapter = $this->createAdapterMock(['findByType']);
        $pageAdapter
            ->expects($this->once())
            ->method('findByType')
            ->with('error_404')
            ->willReturn(new Collection([$page], 'tl_page'))
        ;

        $framework = $this->createContaoFrameworkStub([PageModel::class => $pageAdapter]);
        $request = $this->mockRequestWithPath('/');
        $candidates = $this->createStub(Candidates::class);

        $provider = new Route404Provider(
            $framework,
            $candidates,
            $this->createStub(PageRegistry::class),
        );

        $routes = $provider->getRouteCollectionForRequest($request)->all();

        $this->assertCount(1, $routes);
        $this->assertArrayHasKey('tl_page.17.error_404', $routes);

        $route = $routes['tl_page.17.error_404'];

        $this->assertInstanceOf(Route::class, $route);
        $this->assertSame('.*', $route->getRequirement('_url_fragment'));
        $this->assertTrue($route->getOption('utf8'));
        $this->assertSame('example.com', $route->getHost());
        $this->assertSame(['https'], $route->getSchemes());
        $this->assertSame('/{_url_fragment}', $route->getPath());
    }

    public function testCreatesTwoRoutesWithLocale(): void
    {
        $page = $this->createClassWithPropertiesStub(PageModel::class, [
            'id' => 17,
            'rootId' => 1,
            'type' => 'error_404',
            'domain' => 'example.com',
            'rootUseSSL' => true,
            'rootLanguage' => 'de',
            'urlPrefix' => 'de',
        ]);

        $pageAdapter = $this->createAdapterMock(['findByType']);
        $pageAdapter
            ->expects($this->once())
            ->method('findByType')
            ->with('error_404')
            ->willReturn(new Collection([$page], 'tl_page'))
        ;

        $framework = $this->createContaoFrameworkStub([PageModel::class => $pageAdapter]);
        $request = $this->mockRequestWithPath('/');
        $candidates = $this->createStub(Candidates::class);

        $provider = new Route404Provider(
            $framework,
            $candidates,
            $this->createStub(PageRegistry::class),
        );

        $routes = $provider->getRouteCollectionForRequest($request)->all();

        $this->assertCount(2, $routes);
        $this->assertArrayHasKey('tl_page.17.error_404', $routes);
        $this->assertArrayHasKey('tl_page.17.error_404.locale', $routes);

        $route = $routes['tl_page.17.error_404'];
        $this->assertInstanceOf(Route::class, $route);
        $this->assertSame('.*', $route->getRequirement('_url_fragment'));
        $this->assertTrue($route->getOption('utf8'));
        $this->assertSame('example.com', $route->getHost());
        $this->assertSame(['https'], $route->getSchemes());
        $this->assertSame('/{_url_fragment}', $route->getPath());

        $route = $routes['tl_page.17.error_404.locale'];
        $this->assertInstanceOf(Route::class, $route);
        $this->assertSame('.*', $route->getRequirement('_url_fragment'));
        $this->assertTrue($route->getOption('utf8'));
        $this->assertSame('example.com', $route->getHost());
        $this->assertSame(['https'], $route->getSchemes());
        $this->assertSame('/de/{_url_fragment}', $route->getPath());
    }

    #[DataProvider('sortRoutesProvider')]
    public function testCorrectlySortRoutes(array $expectedRoutes, array $languages, array ...$pagesData): void
    {
        $pages = [];

        foreach ($pagesData as $row) {
            $pages[] = $this->createClassWithPropertiesStub(PageModel::class, [
                'domain' => '',
                'rootId' => 1,
                'rootUseSSL' => false,
                'rootLanguage' => 'de',
                'rootIsFallback' => true,
                'rootSorting' => 0,
                ...$row,
            ]);
        }

        $pageAdapter = $this->createAdapterMock(['findByType']);
        $pageAdapter
            ->expects($this->once())
            ->method('findByType')
            ->with('error_404')
            ->willReturn(new Collection($pages, 'tl_page'))
        ;

        $framework = $this->createContaoFrameworkStub([PageModel::class => $pageAdapter]);
        $request = $this->mockRequestWithPath('/', $languages);
        $candidates = $this->createStub(Candidates::class);

        $provider = new Route404Provider(
            $framework,
            $candidates,
            $this->createStub(PageRegistry::class),
        );

        $routes = $provider->getRouteCollectionForRequest($request)->all();

        $this->assertCount(\count($expectedRoutes), $routes);

        foreach (array_keys($routes) as $name) {
            $this->assertSame(array_shift($expectedRoutes), $name);
        }
    }

    public static function sortRoutesProvider(): iterable
    {
        yield 'adds page' => [
            ['tl_page.42.error_404'],
            ['en'],
            ['id' => 42, 'type' => 'error_404', 'urlPrefix' => ''],
        ];

        yield 'sorts page with locale first' => [
            ['tl_page.42.error_404.locale', 'tl_page.42.error_404'],
            ['en'],
            ['id' => 42, 'type' => 'error_404', 'urlPrefix' => 'en'],
        ];

        yield 'sorts page with domain first' => [
            ['tl_page.42.error_404', 'tl_page.17.error_404'],
            ['en'],
            ['id' => 17, 'type' => 'error_404', 'urlPrefix' => ''],
            ['id' => 42, 'type' => 'error_404', 'domain' => 'example.com', 'urlPrefix' => ''],
        ];

        yield 'sorts pages with locales first' => [
            ['tl_page.42.error_404.locale', 'tl_page.17.error_404.locale', 'tl_page.42.error_404', 'tl_page.17.error_404'],
            ['en'],
            ['id' => 17, 'type' => 'error_404', 'urlPrefix' => 'en'],
            ['id' => 42, 'type' => 'error_404', 'domain' => 'example.com', 'urlPrefix' => 'en'],
        ];

        yield 'sorts pages by preferred locale' => [
            ['tl_page.42.error_404', 'tl_page.17.error_404'],
            ['de'],
            ['id' => 17, 'type' => 'error_404', 'rootLanguage' => 'en', 'urlPrefix' => ''],
            ['id' => 42, 'type' => 'error_404', 'rootLanguage' => 'de', 'urlPrefix' => ''],
        ];
    }

    public function testIgnoresRoutesWithoutRootId(): void
    {
        $page = $this->createClassWithPropertiesMock(PageModel::class);
        $page->id = 17;
        $page->type = 'error_404';

        $page
            ->expects($this->once())
            ->method('loadDetails')
        ;

        $pageAdapter = $this->createAdapterMock(['findByType']);
        $pageAdapter
            ->expects($this->once())
            ->method('findByType')
            ->with('error_404')
            ->willReturn(new Collection([$page], 'tl_page'))
        ;

        $framework = $this->createContaoFrameworkStub([PageModel::class => $pageAdapter]);
        $request = $this->mockRequestWithPath('/');

        $provider = new Route404Provider(
            $framework,
            $this->createStub(Candidates::class),
            $this->createStub(PageRegistry::class),
        );

        $routes = $provider->getRouteCollectionForRequest($request)->all();

        $this->assertEmpty($routes);
    }

    public function testIgnoresPagesWithNoRootPageFoundException(): void
    {
        $page = $this->createClassWithPropertiesMock(PageModel::class);
        $page->id = 17;
        $page->type = 'error_404';
        $page->rootId = 1;

        $page
            ->expects($this->once())
            ->method('loadDetails')
            ->willThrowException(new NoRootPageFoundException())
        ;

        $pageAdapter = $this->createAdapterMock(['findByType']);
        $pageAdapter
            ->expects($this->once())
            ->method('findByType')
            ->with('error_404')
            ->willReturn(new Collection([$page], 'tl_page'))
        ;

        $framework = $this->createContaoFrameworkStub([PageModel::class => $pageAdapter]);
        $request = $this->mockRequestWithPath('/');

        $provider = new Route404Provider(
            $framework,
            $this->createStub(Candidates::class),
            $this->createStub(PageRegistry::class),
        );

        $routes = $provider->getRouteCollectionForRequest($request)->all();

        $this->assertEmpty($routes);
    }

    private function mockRequestWithPath(string $path, array $languages = ['en']): Request&Stub
    {
        $request = $this->createStub(Request::class);
        $request
            ->method('getPathInfo')
            ->willReturn($path)
        ;

        $request
            ->method('getLanguages')
            ->willReturn($languages)
        ;

        return $request;
    }
}
