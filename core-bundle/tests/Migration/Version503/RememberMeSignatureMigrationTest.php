<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Migration\Version503;

use Contao\BackendUser;
use Contao\CoreBundle\Migration\Version503\RememberMeSignatureMigration;
use Contao\FrontendUser;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

class RememberMeSignatureMigrationTest extends TestCase
{
    public function testDoesNotRunWithoutTokenTable(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        $this->assertFalse((new RememberMeSignatureMigration($connection))->shouldRun());

        $connection->close();
    }

    public function testDoesNotRunWithoutRequiredColumns(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (['series VARCHAR(88)', 'class VARCHAR(100)', 'value VARCHAR(88)'] as $columns) {
            $connection->executeStatement('CREATE TABLE rememberme_token ('.$columns.')');

            $this->assertFalse((new RememberMeSignatureMigration($connection))->shouldRun());

            $connection->executeStatement('DROP TABLE rememberme_token');
        }

        $connection->close();
    }

    public function testRemovesOnlyLegacyContaoTokens(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE rememberme_token (series VARCHAR(88) PRIMARY KEY, class VARCHAR(100), value VARCHAR(88))');

        $migration = new RememberMeSignatureMigration($connection);

        $this->assertFalse($migration->shouldRun());

        foreach ([BackendUser::class, FrontendUser::class, 'App\\User'] as $index => $class) {
            $connection->insert('rememberme_token', ['series' => 'signed_'.$index, 'class' => $class, 'value' => 'random.digest']);
        }

        $connection->insert('rememberme_token', ['series' => 'legacy_other', 'class' => 'App\\User', 'value' => 'random']);

        $this->assertFalse($migration->shouldRun());

        foreach ([BackendUser::class, FrontendUser::class] as $index => $class) {
            $connection->insert('rememberme_token', ['series' => 'legacy_'.$index, 'class' => $class, 'value' => 'random']);
        }

        $this->assertTrue($migration->shouldRun());
        $this->assertTrue($migration->run()->isSuccessful());
        $this->assertSame(
            ['legacy_other', 'signed_0', 'signed_1', 'signed_2'],
            $connection->fetchFirstColumn('SELECT series FROM rememberme_token ORDER BY series'),
        );
        $this->assertFalse($migration->shouldRun());
        $this->assertTrue($migration->run()->isSuccessful());
        $this->assertSame(4, (int) $connection->fetchOne('SELECT COUNT(*) FROM rememberme_token'));

        $connection->close();
    }
}
