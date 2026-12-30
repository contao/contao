<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\TestCase;

use Contao\System;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Schema\Table;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Yaml\Yaml;

abstract class FunctionalTestCase extends WebTestCase
{
    private static array $tableColumns = [];

    private static array $tableSchemas = [];

    private static int $alterCount = -1;

    private static bool $supportsAlterCount;

    protected function tearDown(): void
    {
        parent::tearDown();

        // Remove objects imported via System::importStatic()
        new \ReflectionClass(System::class)->setStaticPropertyValue('arrStaticObjects', []);

        // Remove the default exception handler
        restore_exception_handler();
    }

    protected static function loadFixtures(array $yamlFiles): void
    {
        if (!self::$booted) {
            throw new \RuntimeException('Please boot the kernel before calling '.__METHOD__);
        }

        static::resetDatabaseSchema();

        $connection = self::getContainer()->get('doctrine')->getConnection();

        foreach ($yamlFiles as $file) {
            self::importFixture($connection, $file);
        }
    }

    protected static function resetDatabaseSchema(): void
    {
        if (!self::$booted) {
            throw new \RuntimeException('Please boot the kernel before calling '.__METHOD__);
        }

        $doctrine = self::getContainer()->get('doctrine');

        /** @var Connection $connection */
        $connection = $doctrine->getConnection();

        $getAlterCount = static fn (): int => (int) $connection->fetchOne(
            <<<'SQL'
                SELECT SUM(total)
                FROM sys.host_summary_by_statement_type
                WHERE statement IN (
                    'create_view',
                    'drop_index',
                    'create_index',
                    'drop_table',
                    'alter_table',
                    'create_table'
                )
                SQL,
        );

        if (!isset(self::$supportsAlterCount)) {
            self::$supportsAlterCount = true;

            try {
                $getAlterCount();
            } catch (\Throwable) {
                self::$supportsAlterCount = false;
            }
        }

        if ([] !== self::$tableColumns) {
            if (!self::$supportsAlterCount || $getAlterCount() !== self::$alterCount) {
                $allColumns = $connection->fetchAllNumeric(
                    <<<'SQL'
                        SELECT TABLE_NAME, COLUMN_NAME, COLUMN_DEFAULT, IS_NULLABLE, COLUMN_TYPE, COLLATION_NAME
                        FROM information_schema.COLUMNS
                        WHERE TABLE_SCHEMA = DATABASE()
                        SQL,
                );

                $tableColumns = [];

                foreach ($allColumns as $column) {
                    $tableColumns[$column[0]][] = $column;
                }

                foreach (array_keys(self::$tableColumns) as $tableName) {
                    if ($tableColumns[$tableName] !== self::$tableColumns[$tableName]) {
                        $connection->executeStatement('DROP TABLE '.$connection->quoteSingleIdentifier($tableName));
                        $connection->executeStatement(self::$tableSchemas[$tableName]);
                    }
                }

                self::$alterCount = self::$supportsAlterCount ? $getAlterCount() : -1;
            }

            $tables = $connection->fetchFirstColumn(
                <<<'SQL'
                    SELECT TABLE_NAME
                    FROM information_schema.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
                    SQL,
            );

            if (!$tables) {
                return;
            }

            // InnoDB can report TABLE_ROWS = 0 for non-empty tables.
            $queries = array_map(
                static fn (string $tableName) => 'SELECT ? FROM DUAL WHERE EXISTS (SELECT 1 FROM '.$connection->quoteSingleIdentifier($tableName).')',
                $tables,
            );

            foreach ($connection->fetchFirstColumn(implode(' UNION ALL ', $queries), $tables) as $tableName) {
                $connection->executeStatement('TRUNCATE TABLE '.$connection->quoteSingleIdentifier($tableName));
            }

            return;
        }

        $schemaManager = $connection->createSchemaManager();
        $tables = $schemaManager->introspectTables();

        if ([] !== $tables) {
            $connection->executeStatement('DROP TABLE '.implode(
                ', ',
                array_map(static fn (Table $table) => $table->getObjectName()->toSQL(new MySQLPlatform()), $tables),
            ));
        }

        /** @var EntityManagerInterface $manager */
        $manager = $doctrine->getManager();
        $metadata = $manager->getMetadataFactory()->getAllMetadata();

        $tool = new SchemaTool($manager);
        $tool->createSchema($metadata);

        $allColumns = $connection->fetchAllNumeric(
            <<<'SQL'
                SELECT TABLE_NAME, COLUMN_NAME, COLUMN_DEFAULT, IS_NULLABLE, COLUMN_TYPE, COLLATION_NAME
                FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                SQL,
        );

        foreach ($allColumns as $column) {
            self::$tableColumns[$column[0]][] = $column;
        }

        $platform = $connection->getDatabasePlatform();
        $tables = $schemaManager->introspectTables();

        foreach ($tables as $table) {
            $name = $table->getObjectName();
            $key = $name->getUnqualifiedName()->getValue();

            self::$tableSchemas[$key] = $connection->fetchNumeric("SHOW CREATE TABLE {$name->toSQL($platform)}")[1];
        }

        self::$alterCount = self::$supportsAlterCount ? $getAlterCount() : -1;

        if (0 === self::$alterCount) {
            self::$alterCount = -1;
            self::$supportsAlterCount = false;
        }
    }

    private static function importFixture(Connection $connection, string $file): void
    {
        $data = Yaml::parseFile($file);

        foreach ($data as $table => $rows) {
            foreach ($rows as $row) {
                if ('sql' === $table) {
                    $connection->executeStatement($row);
                    continue;
                }

                $data = [];

                foreach ($row as $key => $value) {
                    $data[$connection->quoteSingleIdentifier($key)] = $value;
                }

                $connection->insert($connection->quoteSingleIdentifier($table), $data);
            }
        }
    }
}
