<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\McpBundle\Tests\Tool;

use Contao\CoreBundle\Routing\Page\PageRoute;
use Contao\McpBundle\Tool\FrontendTools;
use Contao\PageModel;
use Contao\TestCase\ContaoTestCase;
use Mcp\Exception\ToolCallException;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Cmf\Component\Routing\RouteObjectInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class FrontendToolsTest extends ContaoTestCase
{
    public function testInspectsAPageInPreviewModeWithoutUsingTheStatelessParentSession(): void
    {
        $request = Request::create('https://example.org/contao/mcp');
        $request->attributes->set('_stateless', true);

        $stack = new RequestStack();
        $stack->push($request);

        $pageModel = $this->createClassWithPropertiesStub(PageModel::class);
        $pageModel->id = 42;

        $framework = $this->createContaoFrameworkStub([
            PageModel::class => $this->createConfiguredAdapterStub(['findWithDetails' => $pageModel]),
        ]);

        $urlGenerator = $this->createMock(UrlGeneratorInterface::class);
        $urlGenerator
            ->expects($this->once())
            ->method('generate')
            ->with(PageRoute::PAGE_BASED_ROUTE_NAME, [RouteObjectInterface::CONTENT_OBJECT => $pageModel], UrlGeneratorInterface::ABSOLUTE_URL)
            ->willReturn('https://example.org/example.html')
        ;

        $kernel = $this->createMock(HttpKernelInterface::class);
        $kernel
            ->expects($this->once())
            ->method('handle')
            ->with(
                $this->callback(static fn (Request $request): bool => 'https://example.org/example.html' === $request->getUri()
                    && true === $request->attributes->get('_preview')
                    && true === $request->getSession()->get('_contao_frontend_preview')['showUnpublished']
                    && $request->cookies->has($request->getSession()->getName())
                    && $request->getSession()->has('_security_contao_backend')),
                HttpKernelInterface::SUB_REQUEST,
            )
            ->willReturn(new Response('<html><head><title>Example &amp; preview</title></head><body>Unpublished</body></html>', 200, ['Content-Type' => 'text/html; charset=UTF-8']))
        ;

        $result = new FrontendTools($kernel, $stack, $framework, $urlGenerator, $this->createSecurityStub())->inspect(42);

        $this->assertSame(200, $result['status']);
        $this->assertStringContainsString('Unpublished', $result['html']);
        $this->assertFalse($result['truncated']);
        $this->assertFalse($request->hasSession());
    }

    public function testReportsTheRedirectWithoutFollowingIt(): void
    {
        $result = $this->inspectResponse(new RedirectResponse('https://other.example/', 301), 'redirect');

        $this->assertSame(301, $result['status']);
        $this->assertSame('https://other.example/', $result['location']);
    }

    #[TestWith([302])]
    #[TestWith([401])]
    #[TestWith([403])]
    #[TestWith([500])]
    public function testReportsStatusWithoutReturningTheJsonBody(int $status): void
    {
        $result = $this->inspectResponse(new Response('{}', $status, ['Content-Type' => 'application/json']));

        $this->assertSame($status, $result['status']);
        $this->assertSame('', $result['html']);
    }

    public function testRejectsSuccessfulJsonResponses(): void
    {
        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('unsupported content type');

        $this->inspectResponse(new Response('{}', 200, ['Content-Type' => 'application/json']));
    }

    public function testRejectsUnknownPages(): void
    {
        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessageIs('Could not create a frontend preview URL for page ID 42.');

        $stack = new RequestStack();
        $request = Request::create('https://example.org/contao/mcp');
        $stack->push($request);

        new FrontendTools(
            $this->createStub(HttpKernelInterface::class),
            $stack,
            $this->createContaoFrameworkStub([
                PageModel::class => $this->createConfiguredAdapterStub(['findWithDetails' => null]),
            ]),
            $this->createStub(UrlGeneratorInterface::class),
            $this->createSecurityStub(),
        )->inspect(42);
    }

    private function inspectResponse(Response $response, string $type = 'regular'): array
    {
        $stack = new RequestStack();
        $stack->push(Request::create('https://example.org/contao/mcp'));

        $pageModel = $this->createClassWithPropertiesStub(PageModel::class);
        $pageModel->type = $type;

        $framework = $this->createContaoFrameworkStub([
            PageModel::class => $this->createConfiguredAdapterStub(['findWithDetails' => $pageModel]),
        ]);

        return new FrontendTools(
            $this->createConfiguredStub(HttpKernelInterface::class, ['handle' => $response]),
            $stack,
            $framework,
            $this->createConfiguredStub(UrlGeneratorInterface::class, ['generate' => 'https://example.org/example.html']),
            $this->createSecurityStub(),
        )->inspect(42);
    }

    private function createSecurityStub(): Security
    {
        $security = $this->createStub(Security::class);
        $security
            ->method('getToken')
            ->willReturn(new UsernamePasswordToken(new InMemoryUser('admin', null, ['ROLE_USER']), 'contao_mcp', ['ROLE_USER']))
        ;
        $security
            ->method('isGranted')
            ->willReturn(true)
        ;

        return $security;
    }
}
