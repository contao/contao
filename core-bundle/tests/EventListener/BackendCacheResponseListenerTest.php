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

use Contao\CoreBundle\EventListener\BackendCacheResponseListener;
use Contao\CoreBundle\Routing\ScopeMatcher;
use Contao\CoreBundle\Tests\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelInterface;

class BackendCacheResponseListenerTest extends TestCase
{
    public function testIgnoresNonMainRequests(): void
    {
        $response = new Response();

        $event = new ResponseEvent(
            $this->createStub(KernelInterface::class),
            new Request(),
            HttpKernelInterface::SUB_REQUEST,
            $response,
        );

        (new BackendCacheResponseListener($this->createScopeMatcher(false)))($event);

        $this->assertFalse($response->headers->hasCacheControlDirective('no-store'));
    }

    public function testIgnoresNonContaoBackendMainRequests(): void
    {
        $response = new Response();

        $event = new ResponseEvent(
            $this->createStub(KernelInterface::class),
            new Request(),
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        );

        (new BackendCacheResponseListener($this->createScopeMatcher(false)))($event);

        $this->assertFalse($response->headers->hasCacheControlDirective('no-store'));
    }

    public function testMakesResponseUncacheableForMainBackendRequest(): void
    {
        $response = new Response();

        $event = new ResponseEvent(
            $this->createStub(KernelInterface::class),
            new Request(),
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        );

        (new BackendCacheResponseListener($this->createScopeMatcher(true)))($event);

        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    public function testMakesResponseCacheableForTurboGetRequest(): void
    {
        $response = new Response();

        $request = new Request();
        $request->setMethod(Request::METHOD_GET);

        $request->headers->set('x-turbo-request-id', 'foobar');
        $request->headers->set('X-Sec-Purpose', 'prefetch');

        $event = new ResponseEvent(
            $this->createStub(KernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        );

        (new BackendCacheResponseListener($this->createScopeMatcher(true)))($event);

        $this->assertTrue($response->headers->hasCacheControlDirective('max-age'));
    }

    public function testMakesResponseNotCacheableForTurboGetRequestWithoutPrefetchHeader(): void
    {
        $response = new Response();

        $request = new Request();
        $request->setMethod(Request::METHOD_GET);
        $request->headers->set('x-turbo-request-id', 'foobar');

        $event = new ResponseEvent(
            $this->createStub(KernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        );

        (new BackendCacheResponseListener($this->createScopeMatcher(true)))($event);

        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    public function testIgnoresNonHttp200OKRequestsForTurboGetRequest(): void
    {
        $response = new RedirectResponse('https://go-elsewhere.com', Response::HTTP_TEMPORARY_REDIRECT);

        $request = new Request();
        $request->setMethod(Request::METHOD_GET);

        $request->headers->set('x-turbo-request-id', 'foobar');

        $event = new ResponseEvent(
            $this->createStub(KernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        );

        (new BackendCacheResponseListener($this->createScopeMatcher(true)))($event);

        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    public function testMakesResponseNotCacheableForTurboPostRequest(): void
    {
        $response = new Response();

        $request = new Request();
        $request->setMethod(Request::METHOD_POST);

        $request->headers->set('x-turbo-request-id', 'foobar');

        $event = new ResponseEvent(
            $this->createStub(KernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        );

        (new BackendCacheResponseListener($this->createScopeMatcher(true)))($event);

        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    public function testSetsVaryHeader(): void
    {
        $response = new Response();
        $response->setVary('Origin');

        $request = new Request();
        $request->setMethod(Request::METHOD_POST);

        $event = new ResponseEvent(
            $this->createStub(KernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        );

        (new BackendCacheResponseListener($this->createScopeMatcher(true)))($event);

        $this->assertSame(['Origin', 'Accept', 'Turbo-Frame'], $response->getVary());
    }

    private function createScopeMatcher(bool $isBackendMainRequest): ScopeMatcher
    {
        $scopeMatcher = $this->createMock(ScopeMatcher::class);
        $scopeMatcher
            ->expects($this->once())
            ->method('isBackendMainRequest')
            ->willReturn($isBackendMainRequest)
        ;

        return $scopeMatcher;
    }
}
