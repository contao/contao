<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\EventListener;

use Contao\CoreBundle\Csp\CspParser;
use Contao\CoreBundle\EventListener\PrettyErrorScreenListener;
use Contao\CoreBundle\Exception\ForwardPageNotFoundException;
use Contao\CoreBundle\Exception\InsecureInstallationException;
use Contao\CoreBundle\Exception\InternalServerErrorException;
use Contao\CoreBundle\Exception\InternalServerErrorHttpException;
use Contao\CoreBundle\Exception\PageNotFoundException;
use Contao\CoreBundle\Exception\ResponseException;
use Contao\CoreBundle\Exception\ServiceUnavailableException;
use Contao\CoreBundle\Routing\Page\PageRegistry;
use Contao\CoreBundle\Routing\Page\PageRoute;
use Contao\CoreBundle\Routing\PageFinder;
use Contao\CoreBundle\Routing\ResponseContext\Csp\CspHandlerFactory;
use Contao\CoreBundle\Tests\TestCase;
use Contao\CoreBundle\Util\LocaleUtil;
use Contao\PageModel;
use Nelmio\SecurityBundle\ContentSecurityPolicy\PolicyManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationCredentialsNotFoundException;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Error\Error;
use Twig\Loader\FilesystemLoader;
use Twig\Loader\LoaderInterface;
use Twig\TwigFilter;

class PrettyErrorScreenListenerTest extends TestCase
{
    #[DataProvider('provideBackendHtmlErrors')]
    public function testRedirectsUnauthenticatedBackendHtmlErrorsToLogin(string $path, \Exception $exception): void
    {
        $request = Request::create($path, server: ['HTTP_ACCEPT' => 'text/html']);
        $event = $this->getResponseEvent($exception, $request);

        $urlGenerator = $this->createMock(UrlGeneratorInterface::class);
        $urlGenerator
            ->expects($this->once())
            ->method('generate')
            ->with('contao_backend_login')
            ->willReturn('/en/admin/login')
        ;

        $this->getListener(backendRoutePrefix: '/en/admin', urlGenerator: $urlGenerator)($event);

        $this->assertTrue($event->hasResponse());
        $this->assertSame(302, $event->getResponse()->getStatusCode());
        $this->assertSame('/en/admin/login', $event->getResponse()->headers->get('Location'));
        $this->assertFalse($request->attributes->has('_scope'));
    }

    public static function provideBackendHtmlErrors(): iterable
    {
        yield 'unmatched backend path' => ['/en/admin/missing', new NotFoundHttpException(previous: new ResourceNotFoundException())];
        yield 'API-like backend path' => ['/en/admin/apikey', new NotFoundHttpException()];
        yield 'API documentation' => ['/en/admin/api/docs', new NotFoundHttpException()];
        yield 'unsupported method on an API URL' => ['/en/admin/api', new MethodNotAllowedHttpException(['GET', 'HEAD'])];
    }

    public function testDoesNotRedirectAnErrorOnTheLoginRoute(): void
    {
        $request = Request::create('/contao/login', server: ['HTTP_ACCEPT' => 'text/html']);
        $request->attributes->set('_route', 'contao_backend_login');

        $event = $this->getResponseEvent(new \RuntimeException(), $request);

        $this->getListener()($event);

        $this->assertFalse($event->hasResponse());
    }

    #[DataProvider('provideJsonApiErrors')]
    public function testLeavesJsonApiErrorsToSymfony(\Exception $exception, string $accept, string|null $format): void
    {
        $request = Request::create('/en/admin/api/missing', server: ['HTTP_ACCEPT' => $accept]);
        $request->setRequestFormat($format);

        $event = $this->getResponseEvent($exception, $request);

        $this->getListener(backendRoutePrefix: '/en/admin')($event);

        $this->assertFalse($event->hasResponse());
        $this->assertSame($exception, $event->getThrowable());
    }

    public static function provideJsonApiErrors(): iterable
    {
        yield 'JSON requested for an unknown API path' => [new NotFoundHttpException(previous: new ResourceNotFoundException()), 'application/json', null];
        yield 'JSON requested for an unsupported method' => [new MethodNotAllowedHttpException(['GET', 'HEAD']), 'application/json', null];
        yield 'route specifies JSON and the client accepts HTML' => [new NotFoundHttpException(), 'text/html', 'json'];
    }

    #[DataProvider('getPageContentSecurityPolicies')]
    public function testUsesPageContentSecurityPolicy(string $template, int $statusCode, array|null $headers): void
    {
        $loader = new FilesystemLoader();
        $loader->addPath(__DIR__.'/../../contao/templates', 'Contao');

        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension(new Translator('en')));
        $twig->addFilter(new TwigFilter('language_tag', static fn (string $value): string => LocaleUtil::formatAsLanguageTag($value)));
        $twig->addGlobal('app', ['locale' => 'en']);

        // Define all required global variables in "strict_variables" mode
        $twig->addGlobal('language', 'en');
        $twig->addGlobal('statusCode', 500);
        $twig->addGlobal('template', 'error');
        $twig->addGlobal('defaultLabels', []);

        $headerName = isset($headers['Content-Security-Policy-Report-Only']) ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy';
        $policy = $headers[$headerName] ?? "default-src 'self'";
        $rootPage = null;

        if (null !== $headers) {
            $rootPage = $this->mockPageWithProperties([
                'enableCsp' => (bool) $headers,
                'csp' => $policy,
                'cspReportOnly' => 'Content-Security-Policy-Report-Only' === $headerName,
                'cspReportLog' => false,
            ]);
        }

        $event = $this->getResponseEvent(new \RuntimeException());
        $response = new Response();
        $event->setResponse($response);
        $listener = $this->getListener(false, $twig, rootPage: $rootPage);

        $method = new \ReflectionMethod($listener, 'renderTemplate');
        $method->invoke($listener, $template, $statusCode, $event);

        $this->assertSame($response, $event->getResponse());
        $this->assertSame($statusCode, $response->getStatusCode());

        if ([] === $headers) {
            $this->assertFalse($response->headers->has('Content-Security-Policy'));
            $this->assertFalse($response->headers->has('Content-Security-Policy-Report-Only'));
            $this->assertStringNotContainsString('nonce=', $response->getContent());

            return;
        }

        $header = $response->headers->get($headerName);

        $this->assertStringContainsString($policy, $header);
        $this->assertSame(1, preg_match('/<style nonce="([^"]+)">/', $response->getContent(), $matches));
        $this->assertStringContainsString("'nonce-".$matches[1]."'", $header);

        if (503 === $statusCode) {
            $this->assertSame(1, preg_match('/<script[^>]+nonce="([^"]+)"/', $response->getContent(), $matches));
            $this->assertStringContainsString("script-src https://example.com 'nonce-".$matches[1]."'", $header);
        }

        $otherHeaderName = 'Content-Security-Policy' === $headerName ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy';
        $this->assertFalse($response->headers->has($otherHeaderName));
    }

    public static function getPageContentSecurityPolicies(): iterable
    {
        yield 'backend' => ['backend', 500, ['Content-Security-Policy' => 'default-src https://example.com']];
        yield 'frontend report-only' => ['error', 409, ['Content-Security-Policy-Report-Only' => 'default-src https://example.com']];
        yield 'maintenance' => ['service_unavailable', 503, ['Content-Security-Policy' => 'default-src https://example.com']];
        yield 'without CSP' => ['service_unavailable', 503, []];
        yield 'without root page' => ['error', 500, null];
    }

    public function testRendersBackEndExceptions(): void
    {
        $exception = new InternalServerErrorHttpException('', new InternalServerErrorException());
        $event = $this->getResponseEvent($exception, Request::create('/contao/help', server: ['HTTP_ACCEPT' => 'text/html']));

        $listener = $this->getListener(true);
        $listener($event);

        $this->assertTrue($event->hasResponse());
        $this->assertSame(500, $event->getResponse()->getStatusCode());
        $this->assertSame('template: @Contao/error/backend.html.twig', $event->getResponse()->getContent());
    }

    public function testChecksIsGrantedBeforeRenderingBackEndExceptions(): void
    {
        $twig = $this->createStub(Environment::class);
        $framework = $this->createContaoFrameworkStub();
        $pageRegistry = $this->createStub(PageRegistry::class);
        $httpKernel = $this->createStub(HttpKernelInterface::class);
        $pageFinder = $this->createStub(PageFinder::class);

        $security = $this->createStub(Security::class);
        $security
            ->method('isGranted')
            ->willReturnMap([['ROLE_USER', false]])
        ;

        $exception = new InternalServerErrorHttpException('', new InternalServerErrorException());
        $event = $this->getResponseEvent($exception);

        $listener = new PrettyErrorScreenListener(true, $twig, $framework, $security, $pageRegistry, $httpKernel, $pageFinder, $this->mockCspHandlerFactory(), $this->createStub(UrlGeneratorInterface::class));
        $listener($event);

        $this->assertTrue($event->hasResponse());
        $this->assertSame(500, $event->getResponse()->getStatusCode());
    }

    public function testCatchesAuthenticationCredentialsNotFoundExceptionWhenRenderingBackEndExceptions(): void
    {
        $twig = $this->createStub(Environment::class);
        $twig
            ->method('render')
            ->willReturnCallback(static fn (string $template) => "template: $template")
        ;

        $framework = $this->createContaoFrameworkStub();
        $pageRegistry = $this->createStub(PageRegistry::class);
        $httpKernel = $this->createStub(HttpKernelInterface::class);
        $pageFinder = $this->createStub(PageFinder::class);

        $security = $this->createStub(Security::class);
        $security
            ->method('isGranted')
            ->willThrowException(new AuthenticationCredentialsNotFoundException())
        ;

        $exception = new InternalServerErrorHttpException('', new InternalServerErrorException());
        $event = $this->getResponseEvent($exception);

        $listener = new PrettyErrorScreenListener(true, $twig, $framework, $security, $pageRegistry, $httpKernel, $pageFinder, $this->mockCspHandlerFactory(), $this->createStub(UrlGeneratorInterface::class));
        $listener($event);

        $this->assertTrue($event->hasResponse());
        $this->assertSame(500, $event->getResponse()->getStatusCode());
        $this->assertSame('template: @Contao/error/general.html.twig', $event->getResponse()->getContent());
    }

    #[DataProvider('getErrorTypes')]
    public function testCreatesSubrequestForException(int $type, \Exception $exception): void
    {
        $errorPage = $this->mockPageWithProperties([
            'pid' => 1,
            'type' => 'error_'.$type,
            'rootLanguage' => '',
            'urlPrefix' => '',
            'urlSuffix' => '',
        ]);

        $request = $this->getRequest('frontend');
        $request->attributes->set('pageModel', $this->mockPageWithProperties(['rootId' => 1]));

        $httpKernel = $this->createMock(HttpKernelInterface::class);
        $httpKernel
            ->expects($this->once())
            ->method('handle')
            ->willReturn(new Response('foo', $type))
        ;

        $event = $this->getResponseEvent($exception, $request);

        $listener = $this->getListener(false, null, $errorPage, $httpKernel);
        $listener($event);

        $this->assertTrue($event->hasResponse());
        $this->assertSame($type, $event->getResponse()->getStatusCode());
    }

    public static function getErrorTypes(): iterable
    {
        yield [503, new ServiceUnavailableHttpException()];
        yield [404, new NotFoundHttpException('', new PageNotFoundException())];
    }

    public function testHandlesResponseExceptionsWhenForwarding(): void
    {
        $errorPage = $this->mockPageWithProperties([
            'pid' => 1,
            'type' => 'error_404',
            'rootLanguage' => '',
            'urlPrefix' => '',
            'urlSuffix' => '',
        ]);

        $request = $this->getRequest('frontend');
        $request->attributes->set('pageModel', $this->mockPageWithProperties(['rootId' => 1]));

        $httpKernel = $this->createMock(HttpKernelInterface::class);
        $httpKernel
            ->expects($this->once())
            ->method('handle')
            ->willThrowException(new ResponseException(new Response('foo')))
        ;

        $exception = new NotFoundHttpException();
        $event = $this->getResponseEvent($exception, $request);

        $listener = $this->getListener(false, null, $errorPage, $httpKernel);
        $listener($event);

        $this->assertTrue($event->hasResponse());
        $this->assertSame('foo', $event->getResponse()->getContent());
    }

    public function testReplacesThrowableWhenForwarding(): void
    {
        $errorPage = $this->mockPageWithProperties([
            'pid' => 1,
            'type' => 'error_404',
            'rootLanguage' => '',
            'urlPrefix' => '',
            'urlSuffix' => '',
        ]);

        $request = $this->getRequest('frontend');
        $request->attributes->set('pageModel', $this->mockPageWithProperties(['rootId' => 1]));

        $throwable = new \RuntimeException();

        $httpKernel = $this->createMock(HttpKernelInterface::class);
        $httpKernel
            ->expects($this->once())
            ->method('handle')
            ->willThrowException($throwable)
        ;

        $exception = new NotFoundHttpException();
        $event = $this->getResponseEvent($exception, $request);

        $listener = $this->getListener(false, null, $errorPage, $httpKernel);
        $listener($event);

        $this->assertFalse($event->hasResponse());
        $this->assertSame($throwable, $event->getThrowable());
    }

    public function testRendersServiceUnavailableHttpExceptions(): void
    {
        $exception = new ServiceUnavailableHttpException(null, '', new ServiceUnavailableException(''));
        $event = $this->getResponseEvent($exception, $this->getRequest('frontend'));

        $listener = $this->getListener();
        $listener($event);

        $this->assertTrue($event->hasResponse());
        $this->assertSame(503, $event->getResponse()->getStatusCode());
        $this->assertSame('template: @Contao/error/service_unavailable.html.twig', $event->getResponse()->getContent());
    }

    public function testDoesNotRenderExceptionsIfDisabled(): void
    {
        $exception = new ServiceUnavailableHttpException(null, '', new ServiceUnavailableException(''));
        $event = $this->getResponseEvent($exception, $this->getRequest('frontend'));

        $twig = $this->createStub(Environment::class);
        $framework = $this->createContaoFrameworkStub();
        $pageRegistry = $this->createStub(PageRegistry::class);
        $httpKernel = $this->createStub(HttpKernelInterface::class);
        $pageFinder = $this->createStub(PageFinder::class);

        $security = $this->createStub(Security::class);
        $security
            ->method('isGranted')
            ->willReturnMap([['ROLE_USER', false]])
        ;

        $listener = new PrettyErrorScreenListener(false, $twig, $framework, $security, $pageRegistry, $httpKernel, $pageFinder, $this->mockCspHandlerFactory(), $this->createStub(UrlGeneratorInterface::class));
        $listener($event);

        $this->assertFalse($event->hasResponse());
    }

    public function testDoesNotRenderExceptionsUponSubrequests(): void
    {
        $twig = $this->createStub(Environment::class);
        $framework = $this->createContaoFrameworkStub();
        $pageRegistry = $this->createStub(PageRegistry::class);
        $httpKernel = $this->createStub(HttpKernelInterface::class);
        $pageFinder = $this->createStub(PageFinder::class);

        $security = $this->createStub(Security::class);
        $security
            ->method('isGranted')
            ->willReturnMap([['ROLE_USER', true]])
        ;

        $exception = new ServiceUnavailableHttpException(null, '', new ServiceUnavailableException(''));
        $event = $this->getResponseEvent($exception, null, true);

        $listener = new PrettyErrorScreenListener(true, $twig, $framework, $security, $pageRegistry, $httpKernel, $pageFinder, $this->mockCspHandlerFactory(), $this->createStub(UrlGeneratorInterface::class));
        $listener($event);

        $this->assertFalse($event->hasResponse());
    }

    public function testRendersUnknownHttpExceptions(): void
    {
        $event = $this->getResponseEvent(new ConflictHttpException(), $this->getRequest('frontend'));

        $listener = $this->getListener();
        $listener($event);

        $this->assertTrue($event->hasResponse());
        $this->assertSame(409, $event->getResponse()->getStatusCode());
        $this->assertSame('template: @Contao/error/general.html.twig', $event->getResponse()->getContent());
    }

    public function testRendersTheErrorScreen(): void
    {
        $exception = new InternalServerErrorHttpException('', new ForwardPageNotFoundException());
        $event = $this->getResponseEvent($exception, $this->getRequest('frontend'));
        $twig = $this->createStub(Environment::class);
        $count = 0;

        $twig
            ->method('render')
            ->willReturnCallback(
                static function (string $template, array $parameters) use (&$count): string {
                    if (0 === $count++) {
                        throw new Error('foo');
                    }

                    return '<style nonce="'.$parameters['csp_handler']->getNonce('style-src').'"></style>';
                },
            )
        ;

        $listener = $this->getListener(false, $twig);
        $listener($event);

        $this->assertTrue($event->hasResponse());
        $this->assertSame(500, $event->getResponse()->getStatusCode());
        $this->assertSame(1, preg_match('/nonce="([^"]+)"/', $event->getResponse()->getContent(), $matches));
        $this->assertStringContainsString("'nonce-".$matches[1]."'", $event->getResponse()->headers->get('Content-Security-Policy'));
    }

    public function testDoesNothingIfTheFormatIsNotHtml(): void
    {
        $twig = $this->createStub(Environment::class);
        $framework = $this->createContaoFrameworkStub();
        $pageRegistry = $this->createStub(PageRegistry::class);
        $httpKernel = $this->createStub(HttpKernelInterface::class);
        $pageFinder = $this->createStub(PageFinder::class);

        $security = $this->createStub(Security::class);
        $security
            ->method('isGranted')
            ->willReturnMap([['ROLE_USER', true]])
        ;

        $exception = new InternalServerErrorHttpException('', new InsecureInstallationException());
        $event = $this->getResponseEvent($exception, $this->getRequest('frontend', 'json'));

        $listener = new PrettyErrorScreenListener(true, $twig, $framework, $security, $pageRegistry, $httpKernel, $pageFinder, $this->mockCspHandlerFactory(), $this->createStub(UrlGeneratorInterface::class));
        $listener($event);

        $this->assertFalse($event->hasResponse());
    }

    /**
     * Tests that the listener is bypassed if text/html is not accepted.
     */
    public function testDoesNothingIfTextHtmlIsNotAccepted(): void
    {
        $twig = $this->createStub(Environment::class);
        $framework = $this->createContaoFrameworkStub();
        $pageRegistry = $this->createStub(PageRegistry::class);
        $httpKernel = $this->createStub(HttpKernelInterface::class);
        $pageFinder = $this->createStub(PageFinder::class);

        $security = $this->createStub(Security::class);
        $security
            ->method('isGranted')
            ->willReturnMap([['ROLE_USER', true]])
        ;

        $exception = new InternalServerErrorHttpException('', new InsecureInstallationException());
        $event = $this->getResponseEvent($exception, $this->getRequest('backend', 'html', 'application/json'));

        $listener = new PrettyErrorScreenListener(true, $twig, $framework, $security, $pageRegistry, $httpKernel, $pageFinder, $this->mockCspHandlerFactory(), $this->createStub(UrlGeneratorInterface::class));
        $listener($event);

        $this->assertFalse($event->hasResponse());
    }

    public function testDoesNothingIfThePageHandlerDoesNotExist(): void
    {
        $exception = new NotFoundHttpException();
        $event = $this->getResponseEvent($exception);

        $listener = $this->getListener();
        $listener($event);

        $this->assertFalse($event->hasResponse());
    }

    public function testDoesNotLogUnloggableExceptions(): void
    {
        $exception = new InternalServerErrorHttpException('', new InsecureInstallationException());
        $event = $this->getResponseEvent($exception);

        $listener = $this->getListener();
        $listener($event);

        $this->assertTrue($event->hasResponse());
        $this->assertSame(500, $event->getResponse()->getStatusCode());
    }

    public function testRendersBCTemplateIfExists(): void
    {
        $exception = new InternalServerErrorHttpException('', new InternalServerErrorException());
        $event = $this->getResponseEvent($exception, Request::create('/contao/help', server: ['HTTP_ACCEPT' => 'text/html']));

        $loader = $this->createMock(LoaderInterface::class);
        $loader
            ->expects($this->once())
            ->method('exists')
            ->with('@ContaoCore/Error/backend.html.twig')
            ->willReturn(true)
        ;

        $twig = $this->createStub(Environment::class);
        $twig
            ->method('getLoader')
            ->willReturn($loader)
        ;
        $twig
            ->method('render')
            ->willReturnCallback(static fn (string $template) => "template: $template")
        ;

        $listener = $this->getListener(true, $twig);
        $listener($event);

        $this->assertSame('template: @ContaoCore/Error/backend.html.twig', $event->getResponse()->getContent());
    }

    private function getListener(bool $isBackendUser = false, Environment|null $twig = null, PageModel|null $errorPage = null, HttpKernelInterface|null $httpKernel = null, PageModel|null $rootPage = null, string $backendRoutePrefix = '/contao', UrlGeneratorInterface|null $urlGenerator = null): PrettyErrorScreenListener
    {
        if (!$twig) {
            $twig = $this->createStub(Environment::class);
            $twig
                ->method('render')
                ->willReturnCallback(static fn (string $template) => "template: $template")
            ;
        }

        $httpKernel ??= $this->createStub(HttpKernelInterface::class);
        $pageRegistry = $this->createStub(PageRegistry::class);

        if ($errorPage) {
            $pageFinder = $this->createMock(PageFinder::class);
            $pageFinder
                ->expects($this->once())
                ->method('findFirstPageOfTypeForRequest')
                ->with($this->isInstanceOf(Request::class), $errorPage->type)
                ->willReturn($errorPage)
            ;

            $pageRegistry = $this->createMock(PageRegistry::class);
            $pageRegistry
                ->expects($this->once())
                ->method('getRoute')
                ->with($errorPage)
                ->willReturn(new PageRoute($errorPage))
            ;
        } else {
            $pageFinder = $this->createStub(PageFinder::class);
            $pageFinder
                ->method('findRootPageForRequest')
                ->willReturn($rootPage)
            ;
        }

        $framework = $this->createContaoFrameworkStub();

        $security = $this->createStub(Security::class);
        $security
            ->method('isGranted')
            ->willReturnMap([['ROLE_USER', $isBackendUser]])
        ;

        return new PrettyErrorScreenListener(true, $twig, $framework, $security, $pageRegistry, $httpKernel, $pageFinder, $this->mockCspHandlerFactory(), $urlGenerator ?? $this->createStub(UrlGeneratorInterface::class), $backendRoutePrefix);
    }

    private function getRequest(string $scope = 'backend', string $format = 'html', string $accept = 'text/html'): Request
    {
        $request = new Request();
        $request->headers->set('Accept', $accept);

        $request->attributes->set('_scope', $scope);
        $request->attributes->set('_format', $format);

        return $request;
    }

    private function getResponseEvent(\Exception $exception, Request|null $request = null, bool $isSubRequest = false): ExceptionEvent
    {
        $kernel = $this->createStub(KernelInterface::class);
        $type = $isSubRequest ? HttpKernelInterface::SUB_REQUEST : HttpKernelInterface::MAIN_REQUEST;

        return new ExceptionEvent($kernel, $request ?? $this->getRequest(), $type, $exception);
    }

    private function mockCspHandlerFactory(): CspHandlerFactory
    {
        return new CspHandlerFactory(new CspParser(new PolicyManager()), $this->createStub(UrlGeneratorInterface::class));
    }

    private function mockPageWithProperties(array $properties = []): PageModel&Stub
    {
        $page = $this->createClassWithPropertiesStub(PageModel::class, $properties);
        $page
            ->method('loadDetails')
            ->willReturnSelf()
        ;

        return $page;
    }
}
