<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Security\Authenticator;

use Contao\BackendUser;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationSuccessHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\InteractiveAuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

class BackendPreviewAuthenticator extends AbstractAuthenticator implements InteractiveAuthenticatorInterface
{
    /**
     * @param UserProviderInterface<UserInterface> $userProvider
     */
    public function __construct(
        private readonly UserProviderInterface $userProvider,
        private readonly AuthenticationSuccessHandlerInterface $successHandler,
        private readonly AuthenticationFailureHandlerInterface $failureHandler,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly UriSigner $uriSigner,
    ) {
    }

    public function supports(Request $request): bool
    {
        return $request->isMethod('GET') && 'contao_backend_preview_login' === $request->attributes->get('_route');
    }

    public function authenticate(Request $request): Passport
    {
        if (!$this->uriSigner->checkRequest($request) || $request->query->getInt('expires') <= time()) {
            throw new BadCredentialsException('Invalid or expired preview login URL.');
        }

        $username = $request->query->all()['user'] ?? null;

        if (!\is_string($username) || '' === $username) {
            throw new BadCredentialsException('Invalid preview login user.');
        }

        return new SelfValidatingPassport(new UserBadge(
            $username,
            function (string $identifier) use ($request): BackendUser {
                $user = $this->userProvider->loadUserByIdentifier($identifier);

                if (!$user instanceof BackendUser || (string) $user->lastLogin !== $request->query->getString('lastLogin')) {
                    throw new BadCredentialsException('Invalid preview login user.');
                }

                return $user;
            },
        ));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): Response|null
    {
        return $this->successHandler->onAuthenticationSuccess($request, $token);
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        $this->failureHandler->onAuthenticationFailure($request, $exception);

        return new RedirectResponse($this->urlGenerator->generate('contao_backend_login'));
    }

    public function isInteractive(): bool
    {
        return true;
    }
}
