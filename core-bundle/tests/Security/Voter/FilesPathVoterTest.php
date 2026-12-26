<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Security\Voter;

use Contao\BackendUser;
use Contao\CoreBundle\DataContainer\DcaHierarchy;
use Contao\CoreBundle\Filesystem\Reference\PathReference;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\Voter\BackendAccessVoter;
use Contao\CoreBundle\Security\Voter\FilesPathVoter;
use Contao\CoreBundle\Tests\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

class FilesPathVoterTest extends TestCase
{
    public function testChecksFileMountsRelativeToTheConfiguredUploadPath(): void
    {
        $user = $this->createClassWithPropertiesStub(BackendUser::class, ['filemounts' => ['uploads/photos']]);

        $token = $this->createStub(TokenInterface::class);
        $token
            ->method('getUser')
            ->willReturn($user)
        ;

        $backendVoter = new BackendAccessVoter($this->createContaoFrameworkStub(), $this->createStub(DcaHierarchy::class));
        $voter = new FilesPathVoter(new AccessDecisionManager([$backendVoter]), 'uploads');

        $root = new PathReference('files', 'photos');
        $file = new PathReference('files', 'photos/a.jpg');
        $other = new PathReference('files', 'documents/a.pdf');

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($token, $root, [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH]));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, $root, [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_SUBPATH]));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($token, $file, [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_SUBPATH]));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, $other, [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH]));
    }

    public function testAbstainsForOtherFilesystemsAndLegacyPaths(): void
    {
        $token = $this->createStub(TokenInterface::class);

        $decisions = $this->createMock(AccessDecisionManagerInterface::class);
        $decisions
            ->expects($this->never())
            ->method('decide')
        ;

        $voter = new FilesPathVoter($decisions, 'uploads');

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, new PathReference('gallery', 'a.jpg'), [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH]));
        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, 'uploads/a.jpg', [ContaoCorePermissions::USER_CAN_ACCESS_PATH]));
    }
}
