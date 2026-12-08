<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\OAuthServerBundle\Backend;

use Contao\BackendUser;
use Contao\OAuthServerBundle\Repository\OAuthServerTokenRepository;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;

/**
 * @internal
 */
final readonly class OAuthTokenManager
{
    public const string FORM_SUBMIT = 'tl_oauth_server_tokens_actions';

    public function __construct(
        private OAuthServerTokenRepository $repository,
        private Environment $twig,
    ) {
    }

    public function handleRequest(Request $request, BackendUser $user): bool
    {
        if (self::FORM_SUBMIT !== $request->request->get('FORM_SUBMIT')) {
            return false;
        }

        $clientId = $request->request->getString('revoke_oauth_client');

        if ('' !== $clientId) {
            $this->repository->revokeAllForUserAndClient($user->getUserIdentifier(), $clientId);
        }

        return true;
    }

    public function render(BackendUser $user): string
    {
        return $this->twig->render('@ContaoOAuthServer/backend/security_tokens.html.twig', [
            'clients' => $this->getClients($user),
            'form_submit' => self::FORM_SUBMIT,
        ]);
    }

    /**
     * Access and refresh tokens are not linked, they are grouped by client.
     *
     * @return list<array{client_id: string, name: string|null, host: string, expires: \DateTimeImmutable}>
     */
    private function getClients(BackendUser $user): array
    {
        $clients = [];

        foreach ($this->repository->findActiveForUser($user->getUserIdentifier()) as $token) {
            if (null === ($clientId = $token->getClientId())) {
                continue;
            }

            $name = $token->getClientName();
            $expires = $token->getExpires();

            if (!isset($clients[$clientId])) {
                $clients[$clientId] = [
                    'client_id' => $clientId,
                    'name' => $name,
                    'host' => parse_url($clientId, PHP_URL_HOST) ?: $clientId,
                    'expires' => $expires,
                ];

                continue;
            }

            // Prefer the name of the most recently issued token
            if ($clients[$clientId]['expires'] < $expires) {
                $clients[$clientId]['expires'] = $expires;
                $clients[$clientId]['name'] = $name ?? $clients[$clientId]['name'];
            } else {
                $clients[$clientId]['name'] ??= $name;
            }
        }

        return array_values($clients);
    }
}
