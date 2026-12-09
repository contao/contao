<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\OAuthServerBundle\Repository;

use Contao\OAuthServerBundle\Entity\OAuthServerToken;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @template-extends ServiceEntityRepository<OAuthServerToken>
 *
 * @internal
 */
class OAuthServerTokenRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OAuthServerToken::class);
    }

    public function add(OAuthServerToken $token): void
    {
        $this->getEntityManager()->persist($token);
        $this->getEntityManager()->flush();
    }

    public function revoke(string $type, string $identifier): void
    {
        $this->findOneBy(['type' => $type, 'identifier' => $identifier])?->revoke();
        $this->getEntityManager()->flush();
    }

    public function isRevoked(string $type, string $identifier): bool
    {
        return $this->findOneBy(['type' => $type, 'identifier' => $identifier])?->isRevoked() ?? true;
    }

    /**
     * @return list<OAuthServerToken>
     */
    public function findActiveForUser(string $userIdentifier): array
    {
        return $this->createQueryBuilder('t')
            ->where('t.userIdentifier = :userIdentifier')
            ->andWhere('t.type IN (:types)')
            ->andWhere('t.revoked = false')
            ->andWhere('t.expires > :now')
            ->setParameter('userIdentifier', $userIdentifier)
            ->setParameter('types', [OAuthServerToken::TYPE_ACCESS, OAuthServerToken::TYPE_REFRESH])
            ->setParameter('now', new \DateTimeImmutable(), 'datetime_immutable')
            ->getQuery()
            ->getResult()
        ;
    }

    public function revokeAllForUserAndClient(string $userIdentifier, string $clientId): void
    {
        $this->createQueryBuilder('t')
            ->update()
            ->set('t.revoked', ':revoked')
            ->where('t.userIdentifier = :userIdentifier')
            ->andWhere('t.clientId = :clientId')
            ->setParameter('revoked', true)
            ->setParameter('userIdentifier', $userIdentifier)
            ->setParameter('clientId', $clientId)
            ->getQuery()
            ->execute()
        ;
    }

    public function purgeExpired(\DateTimeImmutable $before): int
    {
        return (int) $this->createQueryBuilder('t')
            ->delete()
            ->where('t.expires < :before')
            ->setParameter('before', $before)
            ->getQuery()
            ->execute()
        ;
    }
}
