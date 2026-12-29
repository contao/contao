<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Security\User;

use Contao\CoreBundle\Security\User\ImplicitAdminUsers;
use Contao\CoreBundle\Tests\TestCase;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;

class ImplicitAdminUsersTest extends TestCase
{
    public function testReturnsNewlyGrantedValues(): void
    {
        $implicitAdminUsers = new ImplicitAdminUsers($this->createConnection());

        $this->assertSame(
            ['theme_import'],
            $implicitAdminUsers->getNewlyGrantedValues('themes', serialize(['layout']), serialize(['layout', 'theme_import'])),
        );
        $this->assertSame([], $implicitAdminUsers->getNewlyGrantedValues('unknown', null, serialize(['foo'])));
        $this->assertSame([], $implicitAdminUsers->getNewlyGrantedValues('themes', null, 'invalid'));
    }

    public function testReturnsFlatGroupWarnings(): void
    {
        $connection = $this->createConnection();
        $connection->executeStatement('CREATE TABLE tl_user_group (modules TEXT, themes TEXT, elements TEXT, frontendModules TEXT, alexf TEXT)');
        $connection->insert('tl_user_group', [
            'modules' => serialize(['themes']),
            'themes' => serialize([]),
            'elements' => serialize([]),
            'frontendModules' => serialize([]),
            'alexf' => serialize(['tl_module::list_table']),
        ]);
        $connection->insert('tl_user_group', [
            'modules' => serialize([]),
            'themes' => serialize([]),
            'elements' => serialize(['unfiltered_html']),
            'frontendModules' => serialize([]),
            'alexf' => serialize([]),
        ]);

        $this->assertSame(
            ['groupListingModule', 'groupUnfilteredHtml'],
            (new ImplicitAdminUsers($connection))->getImplicitAdminWarnings('tl_user_group'),
        );
    }

    public function testOnlyReturnsWarningsForDirectRegularUserPermissions(): void
    {
        $connection = $this->createConnection();
        $connection->executeStatement('CREATE TABLE tl_user (admin INTEGER, inherit TEXT, modules TEXT, themes TEXT, elements TEXT, frontendModules TEXT)');
        $connection->insert('tl_user', ['admin' => 1, 'inherit' => 'extend', 'modules' => serialize(['tpl_editor'])]);
        $connection->insert('tl_user', ['admin' => 0, 'inherit' => 'group', 'modules' => serialize(['settings'])]);
        $connection->insert('tl_user', ['admin' => 0, 'inherit' => 'extend', 'themes' => serialize(['layout'])]);

        $this->assertSame(
            ['userThemeLayout'],
            (new ImplicitAdminUsers($connection))->getImplicitAdminWarnings('tl_user'),
        );
    }

    private function createConnection(): Connection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        // Emulate MySQL's single-row DUAL table in SQLite.
        $connection->executeStatement('CREATE TABLE DUAL (dummy INTEGER)');
        $connection->insert('DUAL', ['dummy' => 1]);

        return $connection;
    }
}
