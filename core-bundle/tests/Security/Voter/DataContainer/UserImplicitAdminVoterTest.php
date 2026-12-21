<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Security\Voter\DataContainer;

use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\DataContainer\CreateAction;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use Contao\CoreBundle\Security\User\ImplicitAdminUsers;
use Contao\CoreBundle\Security\Voter\DataContainer\UserImplicitAdminVoter;
use Contao\CoreBundle\Tests\TestCase;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

class UserImplicitAdminVoterTest extends TestCase
{
    #[DataProvider('provideImplicitAdminValues')]
    public function testDeniesNewImplicitAdminValues(string $table, string $field, string $value): void
    {
        $token = $this->createStub(TokenInterface::class);

        $accessDecisionManager = $this->createMock(AccessDecisionManagerInterface::class);
        $accessDecisionManager
            ->expects($this->once())
            ->method('decide')
            ->with($token, ['ROLE_ADMIN'])
            ->willReturn(false)
        ;

        $subject = new UpdateAction($table, ['id' => 42, $field => serialize(['existing'])], [$field => serialize(['existing', $value])]);
        $voter = new UserImplicitAdminVoter($accessDecisionManager, $this->createImplicitAdminUsers());

        $this->assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, $subject, [ContaoCorePermissions::DC_PREFIX.$table]));
    }

    public function testDeniesImplicitAdminValuesOnCreate(): void
    {
        $token = $this->createStub(TokenInterface::class);

        $accessDecisionManager = $this->createMock(AccessDecisionManagerInterface::class);
        $accessDecisionManager
            ->expects($this->once())
            ->method('decide')
            ->with($token, ['ROLE_ADMIN'])
            ->willReturn(false)
        ;

        $subject = new CreateAction('tl_user_group', ['themes' => serialize(['layout'])]);
        $voter = new UserImplicitAdminVoter($accessDecisionManager, $this->createImplicitAdminUsers());

        $this->assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, $subject, [ContaoCorePermissions::DC_PREFIX.'tl_user_group']));
    }

    public function testAbstainsForAdmins(): void
    {
        $token = $this->createStub(TokenInterface::class);

        $accessDecisionManager = $this->createMock(AccessDecisionManagerInterface::class);
        $accessDecisionManager
            ->expects($this->once())
            ->method('decide')
            ->with($token, ['ROLE_ADMIN'])
            ->willReturn(true)
        ;

        $subject = new UpdateAction('tl_user', ['modules' => serialize([])], ['modules' => serialize(['tpl_editor'])]);
        $voter = new UserImplicitAdminVoter($accessDecisionManager, $this->createImplicitAdminUsers());

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, $subject, [ContaoCorePermissions::DC_PREFIX.'tl_user']));
    }

    public function testAbstainsForExistingOrUnchangedValues(): void
    {
        $accessDecisionManager = $this->createMock(AccessDecisionManagerInterface::class);
        $accessDecisionManager
            ->expects($this->never())
            ->method('decide')
        ;

        $subject = new UpdateAction(
            'tl_user',
            ['modules' => serialize(['tpl_editor']), 'themes' => serialize([])],
            ['modules' => serialize(['tpl_editor', 'foo'])],
        );

        $voter = new UserImplicitAdminVoter($accessDecisionManager, $this->createImplicitAdminUsers());

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($this->createStub(TokenInterface::class), $subject, [ContaoCorePermissions::DC_PREFIX.'tl_user']));
    }

    public static function provideImplicitAdminValues(): iterable
    {
        yield ['tl_user', 'modules', 'tpl_editor'];
        yield ['tl_user_group', 'themes', 'theme_import'];
        yield ['tl_user_group', 'themes', 'layout'];
        yield ['tl_user', 'elements', 'unfiltered_html'];
        yield ['tl_user_group', 'frontendModules', 'unfiltered_html'];
        yield ['tl_user', 'frontendModules', 'listing'];
        yield ['tl_user_group', 'alexf', 'tl_module::list_table'];
        yield ['tl_user_group', 'alexf', 'tl_module::list_fields'];
        yield ['tl_user_group', 'alexf', 'tl_module::list_where'];
        yield ['tl_user_group', 'alexf', 'tl_module::list_search'];
        yield ['tl_user_group', 'alexf', 'tl_module::list_sort'];
        yield ['tl_user_group', 'alexf', 'tl_module::list_info'];
        yield ['tl_user_group', 'alexf', 'tl_module::list_info_where'];
        yield ['tl_user_group', 'alexf', 'tl_content::unfilteredHtml'];
        yield ['tl_user_group', 'alexf', 'tl_module::unfilteredHtml'];
    }

    private function createImplicitAdminUsers(): ImplicitAdminUsers
    {
        return new ImplicitAdminUsers(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
    }
}
