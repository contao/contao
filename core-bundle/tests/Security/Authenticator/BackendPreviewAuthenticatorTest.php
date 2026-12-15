<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Security\Authenticator;

use Contao\BackendUser;
use Contao\CoreBundle\Security\Authenticator\BackendPreviewAuthenticator;
use Contao\CoreBundle\Tests\TestCase;
use Contao\FrontendUser;
use PHPUnit\Framework\Attributes\DataProvider;
use Scheb\TwoFactorBundle\Security\Http\Authenticator\TwoFactorAuthenticator;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationSuccessHandlerInterface;

class BackendPreviewAuthenticatorTest extends TestCase
{
    #[DataProvider('providePreviewLogins')]
    public function testAuthenticatesPreviewLogin(string $change, bool $valid): void
    {
        $user = $this->createClassWithPropertiesStub(BackendUser::class, ['lastLogin' => 123]);

        $parameters = [
            'user' => 'admin',
            'lastLogin' => '123',
            'expires' => time() + ('expired' === $change ? -1 : 10),
            '_target_path' => base64_encode('https://example.org/preview.php/contao/preview?page=42'),
            TwoFactorAuthenticator::FLAG_2FA_COMPLETE => '1',
        ];

        if ('missing expiry' === $change) {
            unset($parameters['expires']);
        }

        if ('missing user' === $change) {
            unset($parameters['user']);
        } elseif ('empty user' === $change) {
            $parameters['user'] = '';
        } elseif ('array user' === $change) {
            $parameters['user'] = ['admin'];
        } elseif ('frontend user' === $change) {
            $user = $this->createClassWithPropertiesStub(FrontendUser::class, ['lastLogin' => 123]);
        }

        $signer = new UriSigner('secret');

        $url = $signer->sign('https://example.org/contao/preview-login?'.http_build_query($parameters));
        $url = match ($change) {
            'host' => str_replace('https://example.org/', 'https://other.example/', $url),
            'scheme' => str_replace('https://example.org/', 'http://example.org/', $url),
            'port' => str_replace('https://example.org/', 'https://example.org:8443/', $url),
            'user' => str_replace('user=admin', 'user=attacker', $url),
            '2fa' => str_replace('2fa_complete=1', '2fa_complete=0', $url),
            'target' => str_replace(urlencode($parameters['_target_path']), urlencode(base64_encode('https://attacker.example')), $url),
            'expiry' => str_replace('expires='.$parameters['expires'], 'expires='.($parameters['expires'] + 100), $url),
            default => $url,
        };

        $request = Request::create($url);
        $request->attributes->set('_route', 'contao_backend_preview_login');

        if ('unsigned' === $change) {
            $request = Request::create('https://example.org/contao/preview-login?'.http_build_query($parameters));
            $request->attributes->set('_route', 'contao_backend_preview_login');
        } elseif ('last login' === $change) {
            $user->lastLogin = 456;
        }

        $provider = $this->createMock(UserProviderInterface::class);
        $provider
            ->expects($valid || \in_array($change, ['last login', 'frontend user'], true) ? $this->once() : $this->never())
            ->method('loadUserByIdentifier')
            ->with('admin')
            ->willReturn($user)
        ;

        $authenticator = $this->getBackendPreviewAuthenticator(userProvider: $provider, uriSigner: $signer);

        $this->assertTrue($authenticator->supports($request));

        if (!$valid) {
            $this->expectException(BadCredentialsException::class);
        }

        $passport = $authenticator->authenticate($request);
        $this->assertSame($user, $passport->getUser());
    }

    public static function providePreviewLogins(): iterable
    {
        yield 'valid' => ['', true];

        foreach (['expired', 'missing expiry', 'unsigned', 'host', 'scheme', 'port', 'user', '2fa', 'target', 'expiry', 'last login', 'missing user', 'empty user', 'array user', 'frontend user'] as $change) {
            yield $change => [$change, false];
        }
    }

    public function testPreviewLoginFailureRedirectsToLoginPage(): void
    {
        $request = Request::create('https://example.org/contao/preview-login');
        $request->attributes->set('_route', 'contao_backend_preview_login');

        $exception = new BadCredentialsException();

        $failureHandler = $this->createMock(AuthenticationFailureHandlerInterface::class);
        $failureHandler
            ->expects($this->once())
            ->method('onAuthenticationFailure')
            ->with($request, $exception)
            ->willReturn(new RedirectResponse($request->getUri()))
        ;

        $router = $this->createMock(RouterInterface::class);
        $router
            ->expects($this->once())
            ->method('generate')
            ->with('contao_backend_login')
            ->willReturn('/contao/login')
        ;

        $authenticator = $this->getBackendPreviewAuthenticator(failureHandler: $failureHandler, router: $router);
        $response = $authenticator->onAuthenticationFailure($request, $exception);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/contao/login', $response->getTargetUrl());
    }

    public function testDoesNotAuthenticatePreviewLoginViaPost(): void
    {
        $request = Request::create('https://example.org/contao/preview-login', 'POST', ['FORM_SUBMIT' => 'tl_login']);
        $request->attributes->set('_route', 'contao_backend_preview_login');

        $this->assertFalse($this->getBackendPreviewAuthenticator()->supports($request));
    }

    public function testDoesNotSupportOtherRoutes(): void
    {
        $request = Request::create('https://example.org/contao/login');
        $request->attributes->set('_route', 'contao_backend_login');

        $this->assertFalse($this->getBackendPreviewAuthenticator()->supports($request));
    }

    public function testDelegatesAuthenticationSuccess(): void
    {
        $request = new Request();
        $token = $this->createStub(TokenInterface::class);
        $response = new Response();

        $handler = $this->createMock(AuthenticationSuccessHandlerInterface::class);
        $handler
            ->expects($this->once())
            ->method('onAuthenticationSuccess')
            ->with($request, $token)
            ->willReturn($response)
        ;

        $authenticator = $this->getBackendPreviewAuthenticator(successHandler: $handler);

        $this->assertTrue($authenticator->isInteractive());
        $this->assertSame($response, $authenticator->onAuthenticationSuccess($request, $token, 'contao_backend'));
    }

    /**
     * @param UserProviderInterface<UserInterface>|null $userProvider
     */
    private function getBackendPreviewAuthenticator(UserProviderInterface|null $userProvider = null, AuthenticationSuccessHandlerInterface|null $successHandler = null, AuthenticationFailureHandlerInterface|null $failureHandler = null, RouterInterface|null $router = null, UriSigner|null $uriSigner = null): BackendPreviewAuthenticator
    {
        return new BackendPreviewAuthenticator(
            $userProvider ?? $this->createStub(UserProviderInterface::class),
            $successHandler ?? $this->createStub(AuthenticationSuccessHandlerInterface::class),
            $failureHandler ?? $this->createStub(AuthenticationFailureHandlerInterface::class),
            $router ?? $this->createStub(RouterInterface::class),
            $uriSigner ?? new UriSigner('secret'),
        );
    }
}
