<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\EventListener\DataContainer;

use Contao\CoreBundle\EventListener\DataContainer\CheckImplicitAdminSaveListener;
use Contao\CoreBundle\Security\User\ImplicitAdminUsers;
use Contao\CoreBundle\Tests\TestCase;
use Contao\DataContainer;
use Doctrine\DBAL\DriverManager;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

class CheckImplicitAdminSaveListenerTest extends TestCase
{
    public function testDoesNotLoadTheCurrentRecordWithoutImplicitAdminValues(): void
    {
        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);

        $dataContainer = $this->mockClassWithProperties(DataContainer::class, ['field' => 'themes']);
        $dataContainer
            ->expects($this->never())
            ->method('getCurrentRecord')
        ;

        $listener = new CheckImplicitAdminSaveListener(
            $this->createImplicitAdminUsers(),
            $authorizationChecker,
            $this->createStub(TranslatorInterface::class),
        );

        $value = serialize(['regular']);

        $this->assertSame($value, $listener($value, $dataContainer));
    }

    public function testAddsAnInformativeErrorForNewImplicitAdminValues(): void
    {
        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker
            ->expects($this->once())
            ->method('isGranted')
            ->with('ROLE_ADMIN')
            ->willReturn(false)
        ;

        $translator = $this->createMock(TranslatorInterface::class);
        $translator
            ->expects($this->exactly(2))
            ->method('trans')
            ->willReturnMap([
                ['MOD.layout', [], 'contao_default', null, 'Layouts'],
                ['ERR.grantAdminOnly', ['Layouts'], 'contao_default', null, 'Only administrators can grant Layouts.'],
            ])
        ;

        $dataContainer = $this->mockClassWithProperties(DataContainer::class, ['field' => 'themes']);
        $dataContainer
            ->expects($this->once())
            ->method('getCurrentRecord')
            ->willReturn(['themes' => serialize([])])
        ;

        $listener = new CheckImplicitAdminSaveListener(
            $this->createImplicitAdminUsers(),
            $authorizationChecker,
            $translator,
        );

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage('Only administrators can grant Layouts.');

        $listener(serialize(['layout']), $dataContainer);
    }

    private function createImplicitAdminUsers(): ImplicitAdminUsers
    {
        return new ImplicitAdminUsers(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
    }
}
