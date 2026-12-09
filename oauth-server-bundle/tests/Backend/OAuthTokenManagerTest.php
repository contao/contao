<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\OAuthServerBundle\Tests\Backend;

use Contao\BackendUser;
use Contao\OAuthServerBundle\Backend\OAuthTokenManager;
use Contao\OAuthServerBundle\Entity\OAuthServerToken;
use Contao\OAuthServerBundle\Repository\OAuthServerTokenRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;

final class OAuthTokenManagerTest extends TestCase
{
    public function testIgnoresOtherForms(): void
    {
        $repository = $this->createMock(OAuthServerTokenRepository::class);
        $repository
            ->expects($this->never())
            ->method('revokeAllForUserAndClient')
        ;

        $manager = new OAuthTokenManager($repository, $this->createStub(Environment::class));
        $request = Request::create('/', 'POST', ['FORM_SUBMIT' => 'tl_pat_actions', 'revoke_oauth_client' => 'https://claude.ai/oauth/client']);

        $this->assertFalse($manager->handleRequest($request, $this->mockUser('k.jones')));
    }

    public function testRevokesTheClientOfTheCurrentUser(): void
    {
        $repository = $this->createMock(OAuthServerTokenRepository::class);
        $repository
            ->expects($this->once())
            ->method('revokeAllForUserAndClient')
            ->with('k.jones', 'https://claude.ai/oauth/client')
        ;

        $manager = new OAuthTokenManager($repository, $this->createStub(Environment::class));

        $request = Request::create(
            '/',
            'POST',
            [
                'FORM_SUBMIT' => OAuthTokenManager::FORM_SUBMIT,
                'revoke_oauth_client' => 'https://claude.ai/oauth/client',
                'user_identifier' => 'j.doe',
            ],
        );

        $this->assertTrue($manager->handleRequest($request, $this->mockUser('k.jones')));
    }

    public function testDoesNotRevokeWithoutClientId(): void
    {
        $repository = $this->createMock(OAuthServerTokenRepository::class);
        $repository
            ->expects($this->never())
            ->method('revokeAllForUserAndClient')
        ;

        $manager = new OAuthTokenManager($repository, $this->createStub(Environment::class));
        $request = Request::create('/', 'POST', ['FORM_SUBMIT' => OAuthTokenManager::FORM_SUBMIT]);

        $this->assertTrue($manager->handleRequest($request, $this->mockUser('k.jones')));
    }

    public function testRendersTheClientsGroupedByClientId(): void
    {
        $early = new \DateTimeImmutable('+1 hour');
        $late = new \DateTimeImmutable('+30 days');

        $repository = $this->createMock(OAuthServerTokenRepository::class);
        $repository
            ->expects($this->once())
            ->method('findActiveForUser')
            ->with('k.jones')
            ->willReturn([
                new OAuthServerToken(OAuthServerToken::TYPE_ACCESS, 'a1', $early, 'https://claude.ai/oauth/client', 'k.jones', 'Claude (old)'),
                new OAuthServerToken(OAuthServerToken::TYPE_REFRESH, 'r1', $late, 'https://claude.ai/oauth/client', 'k.jones', 'Claude'),
                new OAuthServerToken(OAuthServerToken::TYPE_ACCESS, 'a2', $early, 'https://example.com/client', 'k.jones'),
                new OAuthServerToken(OAuthServerToken::TYPE_ACCESS, 'a3', $late, null, 'k.jones'),
            ])
        ;

        $twig = $this->createMock(Environment::class);
        $twig
            ->expects($this->once())
            ->method('render')
            ->with(
                '@ContaoOAuthServer/backend/security_tokens.html.twig',
                [
                    'clients' => [
                        ['client_id' => 'https://claude.ai/oauth/client', 'name' => 'Claude', 'host' => 'claude.ai', 'expires' => $late],
                        ['client_id' => 'https://example.com/client', 'name' => null, 'host' => 'example.com', 'expires' => $early],
                    ],
                    'form_submit' => OAuthTokenManager::FORM_SUBMIT,
                ],
            )
            ->willReturn('<div></div>')
        ;

        $manager = new OAuthTokenManager($repository, $twig);

        $this->assertSame('<div></div>', $manager->render($this->mockUser('k.jones')));
    }

    public function testKeepsTheClientNameOfAnOlderTokenIfTheNewerOneHasNone(): void
    {
        $early = new \DateTimeImmutable('+1 hour');
        $late = new \DateTimeImmutable('+30 days');

        $repository = $this->createStub(OAuthServerTokenRepository::class);
        $repository
            ->method('findActiveForUser')
            ->willReturn([
                new OAuthServerToken(OAuthServerToken::TYPE_ACCESS, 'a1', $late, 'https://claude.ai/oauth/client', 'k.jones'),
                new OAuthServerToken(OAuthServerToken::TYPE_REFRESH, 'r1', $early, 'https://claude.ai/oauth/client', 'k.jones', 'Claude'),
            ])
        ;

        $twig = $this->createMock(Environment::class);
        $twig
            ->expects($this->once())
            ->method('render')
            ->with(
                '@ContaoOAuthServer/backend/security_tokens.html.twig',
                $this->callback(static fn (array $context): bool => 'Claude' === $context['clients'][0]['name'] && $late === $context['clients'][0]['expires']),
            )
            ->willReturn('')
        ;

        new OAuthTokenManager($repository, $twig)->render($this->mockUser('k.jones'));
    }

    private function mockUser(string $username): BackendUser
    {
        $user = $this->createStub(BackendUser::class);
        $user
            ->method('getUserIdentifier')
            ->willReturn($username)
        ;

        return $user;
    }
}
