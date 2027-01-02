<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Repository;

use Contao\CoreBundle\Entity\Altcha;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Symfony\Bridge\Doctrine\ManagerRegistry;

/**
 * @template-extends ServiceEntityRepository<Altcha>
 *
 * @internal
 */
class AltchaRepository extends ServiceEntityRepository
{
    private readonly Connection $connection;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Altcha::class);

        /** @var Connection $connection */
        $connection = $registry->getConnection();

        $this->connection = $connection;
    }

    public function purgeExpiredChallenges(): void
    {
        $table = $this->getClassMetadata()->getTableName();

        $this->connection->executeStatement(
            "DELETE FROM $table WHERE expires < :expires",
            ['expires' => new \DateTimeImmutable()],
            ['expires' => Types::DATETIME_IMMUTABLE],
        );
    }

    public function consume(string $challenge, \DateTimeImmutable $expires): bool
    {
        $table = $this->getClassMetadata()->getTableName();

        try {
            $this->connection->insert(
                $table,
                ['challenge' => $challenge, 'created' => new \DateTimeImmutable(), 'expires' => $expires],
                ['challenge' => Types::STRING, 'created' => Types::DATETIME_IMMUTABLE, 'expires' => Types::DATETIME_IMMUTABLE],
            );
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }
}
