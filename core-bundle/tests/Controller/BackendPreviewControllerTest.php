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

use Contao\BackendUser;
use Contao\CoreBundle\Controller\BackendPreviewController;
use Contao\CoreBundle\Event\ContaoCoreEvents;
use Contao\CoreBundle\Event\PreviewUrlConvertEvent;
use Contao\CoreBundle\Security\Authentication\FrontendPreviewAuthenticator;
use Contao\CoreBundle\Tests\TestCase;
use PHPUnit\Framework\MockObject\MockObject;
use Scheb\TwoFactorBundle\Security\Http\Authenticator\TwoFactorAuthenticator;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\UserInterface;

class BackendPreviewControllerTest extends TestCase
{
    public function testRedirectsToPreviewEntrypoint(): void
    {
        $controller = new BackendPreviewController(
            '/preview.php',
            $this->createMock(FrontendPreviewAuthenticator::class),
            new EventDispatcher(),
            $this->mockSecurityHelper(),
            $this->createStub(UrlGeneratorInterface::class),
            $this->createStub(UriSigner::class),
        );

        $response = $controller(new Request());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/preview.php/', $response->getTargetUrl());
    }

    public function testAddsThePreviewEntrypointAtTheCorrectPosition(): void
    {
        $controller = new BackendPreviewController(
            '/preview.php',
            $this->createMock(FrontendPreviewAuthenticator::class),
            new EventDispatcher(),
            $this->mockSecurityHelper(),
            $this->createStub(UrlGeneratorInterface::class),
            $this->createStub(UriSigner::class),
        );

        $request = Request::create('https://localhost/managed-edition/public/contao/preview?page=123');
        $request->server->set('SCRIPT_NAME', '/managed-edition/public/index.php');
        $request->server->set('SCRIPT_FILENAME', '/managed-edition/public/index.php');

        $response = $controller($request);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/managed-edition/public/preview.php/contao/preview?page=123', $response->getTargetUrl());
    }

    public function testDeniesAccessIfNotGranted(): void
    {
        $controller = new BackendPreviewController(
            '/preview.php',
            $this->createMock(FrontendPreviewAuthenticator::class),
            new EventDispatcher(),
            $this->mockSecurityHelper(false),
            $this->createStub(UrlGeneratorInterface::class),
            $this->createStub(UriSigner::class),
        );

        $request = Request::create('https://localhost/preview.php/en/');
        $request->server->set('SCRIPT_NAME', '/preview.php');
        $request->server->set('SCRIPT_FILENAME', '/preview.php');

        $response = $controller($request);

        $this->assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
    }

    public function testAuthenticatesWhenUserParameterGiven(): void
    {
        $previewAuthenticator = $this->createMock(FrontendPreviewAuthenticator::class);
        $previewAuthenticator
            ->expects($this->once())
            ->method('authenticateFrontendUser')
            ->willReturn(true)
        ;

        $request = Request::create('https://localhost/managed-edition/preview.php/en/');
        $request->query->set('user', '9');

        $request->server->set('SCRIPT_NAME', '/managed-edition/preview.php');
        $request->server->set('SCRIPT_FILENAME', '/managed-edition/preview.php');

        $controller = new BackendPreviewController(
            '/preview.php',
            $previewAuthenticator,
            new EventDispatcher(),
            $this->mockSecurityHelper(),
            $this->createStub(UrlGeneratorInterface::class),
            $this->createStub(UriSigner::class),
        );

        $response = $controller($request);

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testDispatchesPreviewUrlConvertEvent(): void
    {
        $dispatcher = $this->createMock(EventDispatcher::class);
        $dispatcher
            ->expects($this->atLeastOnce())
            ->method('dispatch')
            ->with($this->isInstanceOf(PreviewUrlConvertEvent::class))
        ;

        $controller = new BackendPreviewController(
            '/preview.php',
            $this->createMock(FrontendPreviewAuthenticator::class),
            $dispatcher,
            $this->mockSecurityHelper(),
            $this->createStub(UrlGeneratorInterface::class),
            $this->createStub(UriSigner::class),
        );

        $request = Request::create('https://localhost/preview.php/en/');
        $request->server->set('SCRIPT_NAME', '/preview.php');
        $request->server->set('SCRIPT_FILENAME', '/preview.php');

        $response = $controller($request);

        $this->assertTrue($response->isRedirection());
    }

    /**
     * @dataProvider redirectsFromPreviewUrlConvertEventListener
     */
    public function testRedirectsFromPreviewUrlConvertEvent(string $requestUrl, string $targetUrl, string $expectedLocation): void
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(
            ContaoCoreEvents::PREVIEW_URL_CONVERT,
            static function (PreviewUrlConvertEvent $event) use ($targetUrl): void {
                $event->setUrl($targetUrl);
            },
        );

        $urlGenerator = $this->createMock(UrlGeneratorInterface::class);
        $urlGenerator
            ->expects($this->never())
            ->method('generate')
        ;

        $controller = new BackendPreviewController(
            '/preview.php',
            $this->createMock(FrontendPreviewAuthenticator::class),
            $dispatcher,
            $this->mockSecurityHelper(true, $this->mockClassWithProperties(BackendUser::class)),
            $urlGenerator,
            $this->createStub(UriSigner::class),
        );

        $request = Request::create($requestUrl);
        $request->server->set('SCRIPT_NAME', '/preview.php');
        $request->server->set('SCRIPT_FILENAME', '/preview.php');

        $response = $controller($request);

        $this->assertTrue($response->isRedirection());
        $location = $response->headers->get('Location');

        $this->assertSame($expectedLocation, $location);
    }

    public static function redirectsFromPreviewUrlConvertEventListener(): iterable
    {
        yield 'Redirect to front end' => [
            'https://www.example.com/preview.php/contao/preview?page=17',
            'https://www.example.com/en/foo.html',
            'https://www.example.com/en/foo.html',
        ];

        yield 'Redirect relative to front end' => [
            'https://www.example.com/preview.php/contao/preview?page=17',
            '/en/foo.html',
            '/en/foo.html',
        ];
    }

    /**
     * @dataProvider provideCrossDomainPreviews
     */
    public function testRedirectsToSignedLoginForCrossDomainPreview(string $requestUrl, string $targetUrl, string $expectedTargetPath, string $expectedLoginUrl, bool $twoFactorComplete = false): void
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(
            ContaoCoreEvents::PREVIEW_URL_CONVERT,
            static function (PreviewUrlConvertEvent $event) use ($targetUrl): void {
                $event->setUrl($targetUrl);
            },
        );

        $urlGenerator = $this->createMock(UrlGeneratorInterface::class);
        $urlGenerator
            ->expects($this->once())
            ->method('generate')
            ->with('contao_backend_preview_login', $this->isType('array'), UrlGeneratorInterface::ABSOLUTE_URL)
            ->willReturnCallback(static fn (string $route, array $parameters): string => 'https://www.example.com/contao/preview-login?'.http_build_query($parameters))
        ;

        $uriSigner = new UriSigner('secret');
        $user = $this->mockClassWithProperties(BackendUser::class, ['lastLogin' => 123]);
        $user
            ->method('getUserIdentifier')
            ->willReturn('admin')
        ;

        $controller = new BackendPreviewController(
            '/preview.php',
            $this->createStub(FrontendPreviewAuthenticator::class),
            $dispatcher,
            $this->mockSecurityHelper(true, $user, $twoFactorComplete),
            $urlGenerator,
            $uriSigner,
        );

        $request = Request::create($requestUrl);
        $request->server->set('SCRIPT_NAME', '/preview.php');
        $request->server->set('SCRIPT_FILENAME', '/preview.php');

        $response = $controller($request);

        $this->assertTrue($response->isRedirection());
        $location = $response->headers->get('Location');

        $this->assertTrue($uriSigner->check($location));
        $loginRequest = Request::create($location);
        $this->assertSame('admin', $loginRequest->query->get('user'));
        $this->assertSame('123', $loginRequest->query->get('lastLogin'));
        $this->assertEqualsWithDelta(time() + 10, $loginRequest->query->getInt('expires'), 1);
        $this->assertFalse($loginRequest->query->has('hash'));
        $this->assertSame($expectedTargetPath, base64_decode($loginRequest->query->get('_target_path'), true));
        $this->assertSame($twoFactorComplete, $loginRequest->query->getBoolean(TwoFactorAuthenticator::FLAG_2FA_COMPLETE));
        $this->assertSame($expectedLoginUrl, strtok($location, '?'));
    }

    public static function provideCrossDomainPreviews(): iterable
    {
        yield 'Redirects to preview login URL for cross-domain previews' => [
            'https://www.example.com/preview.php/contao/preview?page=42',
            'https://www.example.org/en/foo.html',
            'https://www.example.org/preview.php/contao/preview?page=42',
            'https://www.example.org/contao/preview-login',
        ];

        yield 'Uses the destination scheme and port' => [
            'https://www.example.com:8443/preview.php/contao/preview?page=42',
            'http://www.example.org:8080/en/foo.html',
            'http://www.example.org:8080/preview.php/contao/preview?page=42',
            'http://www.example.org:8080/contao/preview-login',
        ];

        yield 'Keeps 2FA state for cross-domain previews' => [
            'https://www.example.com/preview.php/contao/preview?page=42',
            'https://www.example.org/en/foo.html',
            'https://www.example.org/preview.php/contao/preview?page=42',
            'https://www.example.org/contao/preview-login',
            true,
        ];
    }

    public function testRedirectsToRootPage(): void
    {
        $controller = new BackendPreviewController(
            '/preview.php',
            $this->createMock(FrontendPreviewAuthenticator::class),
            new EventDispatcher(),
            $this->mockSecurityHelper(),
            $this->createStub(UrlGeneratorInterface::class),
            $this->createStub(UriSigner::class),
        );

        $request = Request::create('https://localhost/preview.php/en/');
        $request->server->set('SCRIPT_NAME', '/preview.php');
        $request->server->set('SCRIPT_FILENAME', '/preview.php');

        $response = $controller($request);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/preview.php/', $response->getTargetUrl());
    }

    private function mockSecurityHelper(bool $granted = true, UserInterface|null $user = null, bool $twoFactorComplete = false): Security&MockObject
    {
        $security = $this->createMock(Security::class);
        $security
            ->method('isGranted')
            ->willReturn($granted)
        ;

        $security
            ->method('getUser')
            ->willReturn($user)
        ;

        if ($user) {
            $token = new UsernamePasswordToken($user, 'contao_backend');

            $token->setAttribute(TwoFactorAuthenticator::FLAG_2FA_COMPLETE, $twoFactorComplete);

            $security
                ->method('getToken')
                ->willReturn($token)
            ;
        }

        return $security;
    }
}
