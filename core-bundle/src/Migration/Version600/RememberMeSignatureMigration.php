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

use Contao\BackendUser;
use Contao\CoreBundle\Migration\AbstractMigration;
use Contao\CoreBundle\Migration\MigrationResult;
use Contao\FrontendUser;
use Doctrine\DBAL\Connection;

/**
 * @internal
 */
class RememberMeSignatureMigration extends AbstractMigration
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function shouldRun(): bool
    {
        $schemaManager = $this->connection->createSchemaManager();

        if (!$schemaManager->tablesExist(['rememberme_token'])) {
            return false;
        }

        $columns = $schemaManager->listTableColumns('rememberme_token');

        if (!isset($columns['class'], $columns['value'])) {
            return false;
        }

        return false !== $this->connection->fetchOne(
            "SELECT 1 FROM rememberme_token WHERE class IN (?, ?) AND value NOT LIKE '%.%' LIMIT 1",
            [BackendUser::class, FrontendUser::class],
        );
    }

    public function run(): MigrationResult
    {
        // Symfony accepts legacy tokens without a signature digest for backwards
        // compatibility.
        $this->connection->executeStatement(
            "DELETE FROM rememberme_token WHERE class IN (?, ?) AND value NOT LIKE '%.%'",
            [BackendUser::class, FrontendUser::class],
        );

        return $this->createResult(true);
    }
}
