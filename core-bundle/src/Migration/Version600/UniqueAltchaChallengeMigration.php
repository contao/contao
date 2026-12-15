<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Migration\Version600;

use Contao\CoreBundle\Migration\AbstractMigration;
use Contao\CoreBundle\Migration\MigrationResult;
use Doctrine\DBAL\Connection;

class UniqueAltchaChallengeMigration extends AbstractMigration
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function shouldRun(): bool
    {
        return $this->connection->createSchemaManager()->tablesExist(['altcha_challenges'])
            && false !== $this->connection->fetchOne('SELECT 1 FROM altcha_challenges GROUP BY challenge HAVING COUNT(*) > 1 LIMIT 1');
    }

    public function run(): MigrationResult
    {
        // Keep the latest expiry so deduplication does not shorten replay protection.
        $this->connection->executeStatement(
            <<<'SQL'
                DELETE duplicate_challenge
                FROM altcha_challenges AS duplicate_challenge
                INNER JOIN altcha_challenges AS other_challenge ON other_challenge.challenge = duplicate_challenge.challenge
                WHERE duplicate_challenge.expires < other_challenge.expires
                   OR (duplicate_challenge.expires = other_challenge.expires AND duplicate_challenge.id > other_challenge.id)
                SQL,
        );

        return $this->createResult(true);
    }
}
