<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Controller;

use Contao\CoreBundle\Controller\RedirectController;
use Contao\CoreBundle\Tests\TestCase;
use Contao\PageModel;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Controller\RedirectController as SymfonyRedirectController;

class RedirectControllerTest extends TestCase
{
    public function testAddsTheHeader(): void
    {
        $response = new RedirectResponse('https://example.com');
        $response->headers = new ResponseHeaderBag();

        $inner = $this->createRedirectControllerMock();
        $inner
            ->expects($this->once())
            ->method('urlRedirectAction')
            ->willReturn($response)
        ;

        $pageModel = $this->createClassWithPropertiesStub(PageModel::class, ['useSSL' => false]);

        $request = Request::create('https://localhost/');
        $request->attributes->set('pageModel', $pageModel);

        $controller = new RedirectController($inner);
        $controller->urlRedirectAction($request, '/foo/bar');

        $this->assertSame('max-age=0', $response->headers->get('Strict-Transport-Security'));
    }

    public function testDoesNotAddTheHeaderForInsecureRequess(): void
    {
        $response = new RedirectResponse('http://example.com');
        $response->headers = new ResponseHeaderBag();

        $inner = $this->createRedirectControllerMock();
        $inner
            ->expects($this->once())
            ->method('urlRedirectAction')
            ->willReturn($response)
        ;

        $pageModel = $this->createClassWithPropertiesStub(PageModel::class, ['useSSL' => false]);

        $request = Request::create('http://localhost/');
        $request->attributes->set('pageModel', $pageModel);

        $controller = new RedirectController($inner);
        $controller->urlRedirectAction($request, '/foo/bar');

        $this->assertNull($response->headers->get('Strict-Transport-Security'));
    }

    public function testDoesNotAddTheHeaderWithoutPageModel(): void
    {
        $response = new RedirectResponse('https://example.com');
        $response->headers = new ResponseHeaderBag();

        $inner = $this->createRedirectControllerMock();
        $inner
            ->expects($this->once())
            ->method('urlRedirectAction')
            ->willReturn($response)
        ;

        $request = Request::create('https://localhost/');

        $controller = new RedirectController($inner);
        $controller->urlRedirectAction($request, '/foo/bar');

        $this->assertNull($response->headers->get('Strict-Transport-Security'));
    }

    public function testDoesNotAddTheHeaderIfRootPageUsesSSL(): void
    {
        $response = new RedirectResponse('https://example.com');
        $response->headers = new ResponseHeaderBag();

        $inner = $this->createRedirectControllerMock();
        $inner
            ->expects($this->once())
            ->method('urlRedirectAction')
            ->willReturn($response)
        ;

        $pageModel = $this->createClassWithPropertiesStub(PageModel::class, ['useSSL' => true]);

        $request = Request::create('https://localhost/');
        $request->attributes->set('pageModel', $pageModel);

        $controller = new RedirectController($inner);
        $controller->urlRedirectAction($request, '/foo/bar');

        $this->assertNull($response->headers->get('Strict-Transport-Security'));
    }

    /**
     * Backwards compatibility with symfony/routing <8.2: remove this method and mock the
     * SymfonyRedirectController class directly once Symfony 8.2 is the minimum version.
     *
     * @return MockObject&SymfonyRedirectController
     */
    private function createRedirectControllerMock(): MockObject
    {
        $class = class_exists(SymfonyRedirectController::class)
            ? SymfonyRedirectController::class
            : \Symfony\Bundle\FrameworkBundle\Controller\RedirectController::class;

        return $this->createMock($class);
    }
}
