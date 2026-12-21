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

use Contao\ArticleModel;
use Contao\CoreBundle\Fixtures\Entity\Foo;
use Contao\CoreBundle\Fixtures\Entity\FooTranslation;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Routing\Content\ContentUrlResolverInterface;
use Contao\CoreBundle\Routing\Content\ContentUrlResult;
use Contao\CoreBundle\Routing\ContentUrlGenerator;
use Contao\CoreBundle\Routing\Page\PageRegistry;
use Contao\CoreBundle\Routing\Page\PageRoute;
use Contao\CoreBundle\Routing\PageUrlGenerator;
use Contao\CoreBundle\Tests\Doctrine\DoctrineTestCase;
use Contao\PageModel;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\UnitOfWork;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Cmf\Component\Routing\RouteObjectInterface;
use Symfony\Cmf\Component\Routing\RouteProviderInterface;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;

class ContentUrlGeneratorTest extends DoctrineTestCase
{
    public function testGeneratesPageUrlUsingUrlGenerator(): void
    {
        $content = $this->mockPageModel(1);
        $route = new PageRoute($content);

        $urlGenerator = $this->createMock(UrlGeneratorInterface::class);
        $urlGenerator
            ->expects($this->once())
            ->method('generate')
            ->with(PageRoute::PAGE_BASED_ROUTE_NAME, [RouteObjectInterface::ROUTE_OBJECT => $route], UrlGeneratorInterface::ABSOLUTE_PATH)
            ->willReturn('https://example.com')
        ;

        $pageRegistry = $this->mockPageRegistry($route);
        $entityManager = $this->createStub(EntityManagerInterface::class);

        $service = new ContentUrlGenerator($urlGenerator, $pageRegistry, $entityManager, $this->createStub(ContaoFramework::class), []);
        $url = $service->generate($content);

        $this->assertSame('https://example.com', $url);
    }

    #[DataProvider('provideRootUrls')]
    public function testGeneratesAbsoluteRootUrl(string $prefix, bool $disableLanguageRedirect, string $expected): void
    {
        $root = $this->createModel(PageModel::class, [
            'id' => 1,
            'type' => 'root',
            'alias' => 'website',
            'domain' => 'example.org',
            'rootUseSSL' => true,
            'urlPrefix' => $prefix,
            'urlSuffix' => '.html',
            'disableLanguageRedirect' => $disableLanguageRedirect,
        ]);

        $registry = $this->mockPageRegistry(new PageRoute($root));
        $generator = new PageUrlGenerator($this->createStub(RouteProviderInterface::class), $registry);

        $service = new ContentUrlGenerator($generator, $registry, $this->createStub(EntityManagerInterface::class), $this->createStub(ContaoFramework::class), [$this->mockResolver()]);
        $service->setContext(new RequestContext('/cms', 'GET', 'backend.example.org'));

        $this->assertSame($expected, $service->generateRootUrl($root));
        $this->assertSame('https://example.org/cms/', $service->generateRootUrl(1, includePrefix: false));
        $this->assertSame($expected, $service->generateRootUrl(1));
    }

    public static function provideRootUrls(): iterable
    {
        yield 'with prefix' => ['en', false, 'https://example.org/cms/en/'];
        yield 'without prefix' => ['', false, 'https://example.org/cms/'];
        yield 'disabled language redirect with prefix' => ['nl', true, 'https://example.org/cms/nl/'];
        yield 'disabled language redirect without a .root route' => ['', true, 'https://example.org/cms/'];
    }

    public function testRejectsNonRootPageForRootUrl(): void
    {
        $page = $this->createModel(PageModel::class, ['id' => 1, 'type' => 'regular']);
        $service = new ContentUrlGenerator($this->mockUrlGenerator(null), $this->mockPageRegistry(null), $this->createStub(EntityManagerInterface::class), $this->createStub(ContaoFramework::class), []);

        $this->expectException(RouteNotFoundException::class);

        $service->generateRootUrl($page);
    }

    public function testRedirectsPageToAnotherPage(): void
    {
        $pageModel1 = $this->mockPageModel(1);
        $pageModel2 = $this->mockPageModel(2);
        $route = new PageRoute($pageModel2);

        $urlGenerator = $this->mockUrlGenerator($route);
        $pageRegistry = $this->mockPageRegistry($route);
        $entityManager = $this->createStub(EntityManagerInterface::class);

        $resolver = $this->mockResolver(
            [$pageModel1, ContentUrlResult::redirect($pageModel2)],
            [$pageModel2, null],
        );

        $service = new ContentUrlGenerator($urlGenerator, $pageRegistry, $entityManager, $this->createStub(ContaoFramework::class), [$resolver]);
        $service->generate($pageModel1);
    }

    /**
     * @param class-string $modelClass
     */
    #[DataProvider('provideCircularRedirectModels')]
    public function testRejectsCircularModelRedirects(string $modelClass, string $routeKey): void
    {
        $content = $this->createModel($modelClass, ['id' => 1]);
        $target = $this->createModel($modelClass, ['id' => 2]);

        $urlGenerator = $this->mockUrlGenerator(null);
        $pageRegistry = $this->mockPageRegistry(null);
        $entityManager = $this->createStub(EntityManagerInterface::class);

        $resolver = $this->mockResolver(
            [$content, ContentUrlResult::redirect($target)],
            [$target, ContentUrlResult::redirect($this->createModel($modelClass, ['id' => 1]))],
        );

        $service = new ContentUrlGenerator($urlGenerator, $pageRegistry, $entityManager, $this->createStub(ContaoFramework::class), [$resolver]);

        $this->expectException(RouteNotFoundException::class);
        $this->expectExceptionMessage(\sprintf('Circular reference while generating the URL for "%s".', $routeKey));

        $service->generate($content);
    }

    public static function provideCircularRedirectModels(): iterable
    {
        yield 'page' => [PageModel::class, 'tl_page.1'];
        yield 'article' => [ArticleModel::class, 'tl_article.1'];
    }

    #[DataProvider('provideEntityIdentifiers')]
    public function testRejectsCircularEntityRedirects(array $fields, array $identifiers, string|null $expectedKey): void
    {
        $content = new \stdClass();
        $target = null === $expectedKey ? $content : clone $content;

        $metadata = $this->createConfiguredStub(ClassMetadata::class, [
            'getIdentifierFieldNames' => $fields,
            'getIdentifierValues' => $identifiers,
            'getTableName' => 'records',
        ]);

        $entityManager = $this->createConfiguredStub(EntityManagerInterface::class, [
            'getClassMetadata' => $metadata,
            'getUnitOfWork' => $this->createStub(UnitOfWork::class),
        ]);

        $resolver = $this->mockResolver([$content, ContentUrlResult::redirect($target)]);
        $service = new ContentUrlGenerator($this->mockUrlGenerator(null), $this->mockPageRegistry(null), $entityManager, $this->createStub(ContaoFramework::class), [$resolver]);

        $this->expectException(RouteNotFoundException::class);
        $this->expectExceptionMessage(\sprintf('Circular reference while generating the URL for "%s".', $expectedKey ?? 'stdClass->'.spl_object_id($content)));

        $service->generate($content);
    }

    public static function provideEntityIdentifiers(): iterable
    {
        yield 'single' => [['id'], ['id' => 0], 'records.0'];
        yield 'composite' => [['language', 'slug'], ['slug' => 'news&events', 'language' => 'en'], 'records.language=en&slug=news%26events'];
        yield 'missing' => [['id'], [], null];
        yield 'incomplete' => [['language', 'slug'], ['language' => 'en'], null];
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testRejectsCircularRedirectsWithAnAssociationAsIdentifier(): void
    {
        $record = new Foo();
        $record->id = 7;

        $content = new FooTranslation($record, 'en');
        $target = new FooTranslation(clone $record, 'en');
        $resolver = $this->mockResolver([$content, ContentUrlResult::redirect($target)]);
        $service = new ContentUrlGenerator($this->mockUrlGenerator(null), $this->mockPageRegistry(null), $this->getTestEntityManager(), $this->createStub(ContaoFramework::class), [$resolver]);

        $this->expectException(RouteNotFoundException::class);
        $this->expectExceptionMessage('Circular reference while generating the URL for "foo_translation.record=7&locale=en".');

        $service->generate($content);
    }

    #[DataProvider('provideDistinctEntityIdentifiers')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testResolvesDistinctEntitiesWithAnAssociationAsIdentifier(int|null $id, string $targetLocale): void
    {
        $record = new Foo();

        if (null !== $id) {
            $record->id = $id;
        }

        $content = new FooTranslation($record, 'en');
        $target = new FooTranslation(clone $record, $targetLocale);

        $resolver = $this->mockResolver(
            [$content, ContentUrlResult::redirect($target)],
            [$target, new ContentUrlResult('https://example.org/')],
        );

        $service = new ContentUrlGenerator($this->mockUrlGenerator(null), $this->mockPageRegistry(null), $this->getTestEntityManager(), $this->createStub(ContaoFramework::class), [$resolver]);

        $this->assertSame('https://example.org/', $service->generate($content));
    }

    public static function provideDistinctEntityIdentifiers(): iterable
    {
        yield 'same record with a different locale' => [7, 'de'];
        yield 'records without an identifier' => [null, 'en'];
    }

    public function testGeneratesParametersForPageModel(): void
    {
        $pageModel1 = $this->mockPageModel(1);
        $pageModel2 = $this->mockPageModel(1);
        $route = new PageRoute($pageModel2);
        $parameters = ['foo' => 'bar'];

        $urlGenerator = $this->mockUrlGenerator($route, $parameters);
        $pageRegistry = $this->mockPageRegistry($route);
        $entityManager = $this->createStub(EntityManagerInterface::class);

        $resolver = $this->mockResolver(
            [$pageModel2, null],
        );

        $service = new ContentUrlGenerator($urlGenerator, $pageRegistry, $entityManager, $this->createStub(ContaoFramework::class), [$resolver]);
        $service->generate($pageModel1, $parameters);
    }

    public function testIgnoresParametersOnRedirect(): void
    {
        $pageModel1 = $this->mockPageModel(1);
        $pageModel2 = $this->mockPageModel(2);
        $route = new PageRoute($pageModel2);
        $parameters = ['foo' => 'bar'];

        $urlGenerator = $this->mockUrlGenerator($route);
        $pageRegistry = $this->mockPageRegistry($route);
        $entityManager = $this->createStub(EntityManagerInterface::class);

        $resolver = $this->mockResolver(
            [$pageModel1, ContentUrlResult::redirect($pageModel2)],
            [$pageModel2, null],
        );

        $service = new ContentUrlGenerator($urlGenerator, $pageRegistry, $entityManager, $this->createStub(ContaoFramework::class), [$resolver]);
        $service->generate($pageModel1, $parameters);
    }

    public function testReturnsAbsoluteUrlResult(): void
    {
        $content = $this->mockPageModel(1);

        $urlGenerator = $this->mockUrlGenerator(null);
        $pageRegistry = $this->mockPageRegistry(null);
        $entityManager = $this->createStub(EntityManagerInterface::class);

        $resolver = $this->mockResolver(
            [$content, new ContentUrlResult('https://example.net')],
        );

        $service = new ContentUrlGenerator($urlGenerator, $pageRegistry, $entityManager, $this->createStub(ContaoFramework::class), [$resolver]);
        $url = $service->generate($content);

        $this->assertSame('https://example.net', $url);
    }

    public function testReturnsAbsoluteUrlResultAfterRedirect(): void
    {
        $pageModel1 = $this->mockPageModel(1);
        $pageModel2 = $this->mockPageModel(2);

        $urlGenerator = $this->mockUrlGenerator(null);
        $pageRegistry = $this->mockPageRegistry(null);
        $entityManager = $this->createStub(EntityManagerInterface::class);

        $resolver = $this->mockResolver(
            [$pageModel1, ContentUrlResult::redirect($pageModel2)],
            [$pageModel2, new ContentUrlResult('https://example.net')],
        );

        $service = new ContentUrlGenerator($urlGenerator, $pageRegistry, $entityManager, $this->createStub(ContaoFramework::class), [$resolver]);
        $url = $service->generate($pageModel1);

        $this->assertSame('https://example.net', $url);
    }

    public function testResolvesStringResult(): void
    {
        $content = $this->mockPageModel(1);

        $urlGenerator = $this->mockUrlGenerator(null);
        $pageRegistry = $this->mockPageRegistry(null);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $result = ContentUrlResult::url('https://example.net');

        $resolver = $this->mockResolver(
            [$content, $result],
            [$result->content, new ContentUrlResult('https://example.net')],
        );

        $service = new ContentUrlGenerator($urlGenerator, $pageRegistry, $entityManager, $this->createStub(ContaoFramework::class), [$resolver]);
        $url = $service->generate($content);

        $this->assertSame('https://example.net', $url);
    }

    public function testResolvesFromMultipleResolvers(): void
    {
        $content = $this->mockPageModel(1);

        $urlGenerator = $this->mockUrlGenerator(null);
        $pageRegistry = $this->mockPageRegistry(null);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $result = ContentUrlResult::url('https://example.net');

        $pageResolver = $this->mockResolver(
            [$content, $result],
            [$result->content, null],
        );

        $stringResolver = $this->mockResolver(
            [$result->content, new ContentUrlResult('https://example.net')],
        );

        $service = new ContentUrlGenerator($urlGenerator, $pageRegistry, $entityManager, $this->createStub(ContaoFramework::class), [$pageResolver, $stringResolver]);
        $url = $service->generate($content);

        $this->assertSame('https://example.net', $url);
    }

    public function testGeneratesContentUrl(): void
    {
        $content = $this->createModel(ArticleModel::class, ['id' => 15]);
        $target = $this->mockPageModel(1);
        $route = new PageRoute($target);

        $urlGenerator = $this->mockUrlGenerator($route);
        $pageRegistry = $this->mockPageRegistry($route);
        $entityManager = $this->createStub(EntityManagerInterface::class);

        $resolver = $this->mockResolver(
            [$content, ContentUrlResult::resolve($target)],
            [$target, null],
        );

        $service = new ContentUrlGenerator($urlGenerator, $pageRegistry, $entityManager, $this->createStub(ContaoFramework::class), [$resolver]);
        $service->generate($content);

        $this->assertSame($content, $route->getContent());
        $this->assertSame('tl_article.15', $route->getRouteKey());
    }

    public function testFetchesContentParametersFromResolvers(): void
    {
        $content = $this->createModel(ArticleModel::class, ['id' => 15]);
        $target = $this->mockPageModel(1);
        $route = new PageRoute($target, 'foo/{parameters}');
        $parameters = ['parameters' => '/articles/15.html'];

        $urlGenerator = $this->mockUrlGenerator($route, $parameters);
        $pageRegistry = $this->mockPageRegistry($route);
        $entityManager = $this->createStub(EntityManagerInterface::class);

        $resolver = $this->mockResolver(
            [$content, ContentUrlResult::resolve($target)],
            [$target, null],
        );
        $resolver
            ->expects($this->once())
            ->method('getParametersForContent')
            ->with($content, $target)
            ->willReturn($parameters)
        ;

        $service = new ContentUrlGenerator($urlGenerator, $pageRegistry, $entityManager, $this->createStub(ContaoFramework::class), [$resolver]);
        $service->generate($content);

        $this->assertSame($content, $route->getContent());
        $this->assertSame('tl_article.15', $route->getRouteKey());
    }

    public function testIgnoresUnknownContentParametersFromResolvers(): void
    {
        $content = $this->createModel(ArticleModel::class, ['id' => 15]);
        $target = $this->mockPageModel(1);
        $route = new PageRoute($target, 'foo/{parameters}');

        $urlGenerator = $this->mockUrlGenerator($route, ['parameters' => '/articles/15.html']);
        $pageRegistry = $this->mockPageRegistry($route);
        $entityManager = $this->createStub(EntityManagerInterface::class);

        $resolver = $this->mockResolver(
            [$content, ContentUrlResult::resolve($target)],
            [$target, null],
        );
        $resolver
            ->expects($this->once())
            ->method('getParametersForContent')
            ->with($content, $target)
            ->willReturn(['parameters' => '/articles/15.html', 'foo' => 'bar'])
        ;

        $service = new ContentUrlGenerator($urlGenerator, $pageRegistry, $entityManager, $this->createStub(ContaoFramework::class), [$resolver]);
        $service->generate($content);

        $this->assertSame($content, $route->getContent());
        $this->assertSame('tl_article.15', $route->getRouteKey());
    }

    private function mockUrlGenerator(PageRoute|null $route, array $parameters = []): MockObject&UrlGeneratorInterface
    {
        $urlGenerator = $this->createMock(UrlGeneratorInterface::class);

        if (!$route) {
            $urlGenerator
                ->expects($this->never())
                ->method('generate')
            ;

            return $urlGenerator;
        }

        $urlGenerator
            ->expects($this->once())
            ->method('generate')
            ->with(
                PageRoute::PAGE_BASED_ROUTE_NAME,
                [...$parameters, RouteObjectInterface::ROUTE_OBJECT => $route],
                UrlGeneratorInterface::ABSOLUTE_PATH,
            )
        ;

        return $urlGenerator;
    }

    private function mockPageRegistry(PageRoute|null $route): MockObject&PageRegistry
    {
        $pageRegistry = $this->createMock(PageRegistry::class);

        if (!$route) {
            $pageRegistry
                ->expects($this->never())
                ->method('getRoute')
            ;

            return $pageRegistry;
        }

        $pageRegistry
            ->expects($this->once())
            ->method('getRoute')
            ->with($route->getPageModel())
            ->willReturn($route)
        ;

        return $pageRegistry;
    }

    private function mockPageModel(int $id): PageModel
    {
        return $this->createModel(PageModel::class, [
            'id' => $id,
            'alias' => 'id-'.$id,
            'domain' => '',
            'rootUseSSL' => true,
            'urlPrefix' => '',
            'urlSuffix' => '',
        ]);
    }

    private function mockResolver(array ...$cases): ContentUrlResolverInterface&MockObject
    {
        $resolver = $this->createMock(ContentUrlResolverInterface::class);
        $resolver
            ->expects($this->exactly(\count($cases)))
            ->method('resolve')
            ->willReturnMap($cases)
        ;

        return $resolver;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $modelClass
     *
     * @return T
     */
    private function createModel(string $modelClass, array $data = []): object
    {
        $ref = new \ReflectionClass($modelClass);
        $model = $ref->newInstanceWithoutConstructor();

        $prop = $ref->getProperty('arrData');
        $prop->setValue($model, $data);

        if (PageModel::class === $modelClass) {
            $prop = $ref->getProperty('blnDetailsLoaded');
            $prop->setValue($model, true);
        }

        return $model;
    }
}
