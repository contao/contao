<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\OAuthServerBundle\AuthorizationServer\Repository;

use Contao\OAuthServerBundle\AuthorizationServer\Entity\AuthCode;
use Contao\OAuthServerBundle\Entity\OAuthServerToken;
use Contao\OAuthServerBundle\Repository\OAuthServerTokenRepository;
use League\OAuth2\Server\Entities\AuthCodeEntityInterface;
use League\OAuth2\Server\Repositories\AuthCodeRepositoryInterface;

/**
 * @internal
 */
class AuthCodeRepository implements AuthCodeRepositoryInterface
{
    public function __construct(private readonly OAuthServerTokenRepository $tokenRepository)
    {
    }

    public function getNewAuthCode(): AuthCodeEntityInterface
    {
        return new AuthCode();
    }

    public function persistNewAuthCode(AuthCodeEntityInterface $authCodeEntity): void
    {
        $this->tokenRepository->add(new OAuthServerToken(
            OAuthServerToken::TYPE_CODE,
            $authCodeEntity->getIdentifier(),
            $authCodeEntity->getExpiryDateTime(),
            $authCodeEntity->getClient()->getIdentifier(),
            $authCodeEntity->getUserIdentifier(),
            $authCodeEntity->getClient()->getName(),
        ));
    }

    public function revokeAuthCode(string $codeId): void
    {
        $this->tokenRepository->revoke(OAuthServerToken::TYPE_CODE, $codeId);
    }

    public function isAuthCodeRevoked(string $codeId): bool
    {
        return $this->tokenRepository->isRevoked(OAuthServerToken::TYPE_CODE, $codeId);
    }
}
