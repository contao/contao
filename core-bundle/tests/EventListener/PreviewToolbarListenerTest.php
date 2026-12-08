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
use Contao\CoreBundle\EventListener\PreviewToolbarListener;
use Contao\CoreBundle\Routing\ResponseContext\Csp\CspHandlerFactory;
use Contao\CoreBundle\Security\Authentication\Token\TokenChecker;
use Contao\CoreBundle\Tests\TestCase;
use Nelmio\SecurityBundle\ContentSecurityPolicy\PolicyManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use Symfony\Component\HttpFoundation\HeaderBag;
use Symfony\Component\HttpFoundation\ParameterBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouterInterface;
use Twig\Environment;
use Twig\Loader\LoaderInterface;

class PreviewToolbarListenerTest extends TestCase
{
    #[DataProvider('getInjectToolbarData')]
    public function testInjectsTheToolbarBeforeTheClosingBodyTag(string $content, string $expected): void
    {
        $listener = new PreviewToolbarListener(
            $this->mockScopeMatcher(),
            $this->mockTokenChecker(),
            $this->mockTwig(),
            $this->mockRouterWithContext(),
            new CspHandlerFactory(new CspParser(new PolicyManager()), $this->createStub(UrlGeneratorInterface::class)),
        );

        $response = new Response($content);

        $m = new \ReflectionMethod($listener, 'injectToolbar');
        $m->invoke($listener, $response, Request::create('/'));

        $this->assertSame($expected, $response->getContent());
    }

    public static function getInjectToolbarData(): iterable
    {
        yield [
            '<html><head></head><body></body></html>',
            "<html><head></head><body>\nCONTAO\n</body></html>",
        ];

        yield [
            '<html><head></head><body><textarea><html><head></head><body></body></html></textarea></body></html>',
            "<html><head></head><body><textarea><html><head></head><body></body></html></textarea>\nCONTAO\n</body></html>",
        ];
    }

    public function testInjectsTheToolbarIntoTheResponse(): void
    {
        $response = new Response('<html><head></head><body></body></html>');

        $event = new ResponseEvent(
            $this->createStub(HttpKernelInterface::class),
            $this->mockRequest(),
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        );

        $listener = new PreviewToolbarListener(
            $this->mockScopeMatcher(),
            $this->mockTokenChecker(),
            $this->mockTwig(),
            $this->mockRouterWithContext(),
            new CspHandlerFactory(new CspParser(new PolicyManager()), $this->createStub(UrlGeneratorInterface::class)),
        );

        $listener($event);

        $this->assertSame("<html><head></head><body>\nCONTAO\n</body></html>", $response->getContent());
    }

    public function testDoesNotInjectTheToolbarIfThereIsNoBackendUser(): void
    {
        $response = new Response('<html><head></head><body></body></html>');
        $response->headers->set('Content-Type', 'text/html; charset=utf-8');

        $event = new ResponseEvent(
            $this->createStub(HttpKernelInterface::class),
            $this->mockRequest(false),
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        );

        $listener = new PreviewToolbarListener(
            $this->mockScopeMatcher(),
            $this->mockTokenChecker(),
            $this->mockTwig(),
            $this->mockRouterWithContext(),
            new CspHandlerFactory(new CspParser(new PolicyManager()), $this->createStub(UrlGeneratorInterface::class)),
        );

        $listener($event);

        $this->assertSame('<html><head></head><body></body></html>', $response->getContent());
    }

    public function testDoesNotInjectTheToolbarIfPreviewAttributeIsNotSet(): void
    {
        $response = new Response('<html><head></head><body></body></html>');
        $response->headers->set('Content-Type', 'text/html; charset=utf-8');

        $event = new ResponseEvent(
            $this->createStub(HttpKernelInterface::class),
            $this->mockRequest(false),
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        );

        $listener = new PreviewToolbarListener(
            $this->mockScopeMatcher(),
            $this->mockTokenChecker(),
            $this->mockTwig(),
            $this->mockRouterWithContext(),
            new CspHandlerFactory(new CspParser(new PolicyManager()), $this->createStub(UrlGeneratorInterface::class)),
        );

        $listener($event);

        $this->assertSame('<html><head></head><body></body></html>', $response->getContent());
    }

    public function testDoesNotInjectTheToolbarIfTheContentTypeIsNotHtml(): void
    {
        $response = new Response('<html><head></head><body></body></html>');
        $response->headers->set('Content-Type', 'text/xml');

        $event = new ResponseEvent(
            $this->createStub(HttpKernelInterface::class),
            $this->mockRequest(),
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        );

        $listener = new PreviewToolbarListener(
            $this->mockScopeMatcher(),
            $this->mockTokenChecker(),
            $this->mockTwig(),
            $this->mockRouterWithContext(),
            new CspHandlerFactory(new CspParser(new PolicyManager()), $this->createStub(UrlGeneratorInterface::class)),
        );

        $listener($event);

        $this->assertSame('<html><head></head><body></body></html>', $response->getContent());
    }

    public function testDoesNotInjectTheToolbarOnContentDispositionAttachment(): void
    {
        $response = new Response('<html><head></head><body></body></html>');
        $response->headers->set('Content-Disposition', 'attachment; filename=test.html');

        $event = new ResponseEvent(
            $this->createStub(HttpKernelInterface::class),
            $this->mockRequest(),
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        );

        $listener = new PreviewToolbarListener(
            $this->mockScopeMatcher(),
            $this->mockTokenChecker(),
            $this->mockTwig(),
            $this->mockRouterWithContext(),
            new CspHandlerFactory(new CspParser(new PolicyManager()), $this->createStub(UrlGeneratorInterface::class)),
        );

        $listener($event);

        $this->assertSame('<html><head></head><body></body></html>', $response->getContent());
    }

    #[DataProvider('getDisallowedStatusCodes')]
    public function testDoesNotInjectToolbarOnDisallowedStatusCodes(int $statusCode, bool $hasSession): void
    {
        $response = new Response('<html><head></head><body></body></html>', $statusCode);
        $response->headers->set('Content-Type', 'text/html; charset=utf-8');

        $event = new ResponseEvent(
            $this->createStub(HttpKernelInterface::class),
            $this->mockRequest(true, false, 'html', $hasSession),
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        );

        $listener = new PreviewToolbarListener(
            $this->mockScopeMatcher(),
            $this->mockTokenChecker(),
            $this->mockTwig(),
            $this->mockRouterWithContext(),
            new CspHandlerFactory(new CspParser(new PolicyManager()), $this->createStub(UrlGeneratorInterface::class)),
        );

        $listener($event);

        $this->assertSame('<html><head></head><body></body></html>', $response->getContent());
    }

    public static function getDisallowedStatusCodes(): iterable
    {
        yield [100, true];
        yield [301, true];
        yield [302, true];
        yield [500, true];
        yield [100, false];
        yield [301, false];
        yield [302, false];
        yield [302, false];
        yield [500, false];
    }

    #[DataProvider('getAllowedStatusCodes')]
    public function testInjectsToolbarOnAllowedStatusCodes(int $statusCode, bool $hasSession): void
    {
        $response = new Response('<html><head></head><body></body></html>');
        $response->headers->set('Content-Type', 'text/html; charset=utf-8');

        $event = new ResponseEvent(
            $this->createStub(HttpKernelInterface::class),
            $this->mockRequest(true, false, 'html', $hasSession),
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        );

        $listener = new PreviewToolbarListener(
            $this->mockScopeMatcher(),
            $this->mockTokenChecker(),
            $this->mockTwig(),
            $this->mockRouterWithContext(),
            new CspHandlerFactory(new CspParser(new PolicyManager()), $this->createStub(UrlGeneratorInterface::class)),
        );

        $listener($event);

        $this->assertSame("<html><head></head><body>\nCONTAO\n</body></html>", $response->getContent());
    }

    public static function getAllowedStatusCodes(): iterable
    {
        yield [200, true];
        yield [201, true];
        yield [202, true];
        yield [401, true];
        yield [403, true];
        yield [404, true];
        yield [200, false];
        yield [201, false];
        yield [202, false];
        yield [401, false];
        yield [403, false];
        yield [404, false];
    }

    public function testDoesNotInjectTheToolbarIntoAnIncompleteHtmlResponse(): void
    {
        $response = new Response('<div>Some content</div>');
        $response->headers->set('Content-Type', 'text/html; charset=utf-8');

        $event = new ResponseEvent(
            $this->createStub(HttpKernelInterface::class),
            $this->mockRequest(),
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        );

        $listener = new PreviewToolbarListener(
            $this->mockScopeMatcher(),
            $this->mockTokenChecker(),
            $this->mockTwig(),
            $this->mockRouterWithContext(),
            new CspHandlerFactory(new CspParser(new PolicyManager()), $this->createStub(UrlGeneratorInterface::class)),
        );

        $listener($event);

        $this->assertSame('<div>Some content</div>', $response->getContent());
    }

    public function testDoesNotInjectTheToolbarUponXmlHttpRequests(): void
    {
        $response = new Response('<html><head></head><body></body></html>');
        $response->headers->set('Content-Type', 'text/html; charset=utf-8');

        $event = new ResponseEvent(
            $this->createStub(HttpKernelInterface::class),
            $this->mockRequest(true, true),
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        );

        $listener = new PreviewToolbarListener(
            $this->mockScopeMatcher(),
            $this->mockTokenChecker(),
            $this->mockTwig(),
            $this->mockRouterWithContext(),
            new CspHandlerFactory(new CspParser(new PolicyManager()), $this->createStub(UrlGeneratorInterface::class)),
        );

        $listener($event);

        $this->assertSame('<html><head></head><body></body></html>', $response->getContent());
    }

    public function testDoesNotInjectTheToolbarUponNonHtmlRequests(): void
    {
        $response = new Response('<html><head></head><body></body></html>');
        $response->headers->set('Content-Type', 'text/html; charset=utf-8');

        $event = new ResponseEvent(
            $this->createStub(HttpKernelInterface::class),
            $this->mockRequest(true, false, 'json'),
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        );

        $listener = new PreviewToolbarListener(
            $this->mockScopeMatcher(),
            $this->mockTokenChecker(),
            $this->mockTwig(),
            $this->mockRouterWithContext(),
            new CspHandlerFactory(new CspParser(new PolicyManager()), $this->createStub(UrlGeneratorInterface::class)),
        );

        $listener($event);

        $this->assertSame('<html><head></head><body></body></html>', $response->getContent());
    }

    #[DataProvider('providePreviewToolbarTemplateScenarios')]
    public function testRendersCorrectTemplate(bool $legacyTemplateExists, string $expectedTemplate): void
    {
        $response = new Response('<html><head></head><body></body></html>');
        $response->headers->set('Content-Type', 'text/html; charset=utf-8');

        $event = new ResponseEvent(
            $this->createStub(HttpKernelInterface::class),
            $this->mockRequest(),
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        );

        $loader = $this->createStub(LoaderInterface::class);
        $loader
            ->method('exists')
            ->willReturnMap([['@ContaoCore/Frontend/preview_toolbar_base_js.html.twig', $legacyTemplateExists]])
        ;

        $twig = $this->createMock(Environment::class);
        $twig
            ->method('getLoader')
            ->willReturn($loader)
        ;

        $twig
            ->expects($this->once())
            ->method('render')
            ->with($expectedTemplate, $this->anything())
        ;

        $listener = new PreviewToolbarListener(
            $this->mockScopeMatcher(),
            $this->mockTokenChecker(),
            $twig,
            $this->mockRouterWithContext(),
            new CspHandlerFactory(new CspParser(new PolicyManager()), $this->createStub(UrlGeneratorInterface::class)),
        );

        $listener($event);
    }

    public static function providePreviewToolbarTemplateScenarios(): iterable
    {
        yield 'legacy template' => [true, '@ContaoCore/Frontend/preview_toolbar_base_js.html.twig'];

        yield 'modern template' => [false, '@Contao/frontend_preview/toolbar_js.html.twig'];
    }

    private function mockRequest(bool $isPreview = true, bool $isXmlHttpRequest = false, string $requestFormat = 'html', bool $hasSession = true): Request&Stub
    {
        $request = $this->createStub(Request::class);
        $request->headers = new HeaderBag();
        $request->attributes = new ParameterBag();

        if ($isPreview) {
            $request->attributes->set('_preview', true);
        }

        $request
            ->method('isXmlHttpRequest')
            ->willReturn($isXmlHttpRequest)
        ;

        $request
            ->method('getRequestFormat')
            ->willReturn($requestFormat)
        ;

        $request
            ->method('getScriptName')
            ->willReturn('preview.php')
        ;

        if ($hasSession) {
            $request->setSession($this->createStub(Session::class));
        }

        return $request;
    }

    private function mockTwig(): Environment&Stub
    {
        $twig = $this->createStub(Environment::class);
        $twig
            ->method('render')
            ->willReturn('CONTAO')
        ;

        return $twig;
    }

    private function mockRouterWithContext(): RouterInterface&Stub
    {
        $router = $this->createStub(RouterInterface::class);
        $router
            ->method('getContext')
            ->willReturn(new RequestContext())
        ;

        return $router;
    }

    private function mockTokenChecker(): Stub&TokenChecker
    {
        $tokenChecker = $this->createStub(TokenChecker::class);
        $tokenChecker
            ->method('hasBackendUser')
            ->willReturn(true)
        ;

        return $tokenChecker;
    }
}
