<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Security\Voter;

use Contao\CommentsBundle\Security\ContaoCommentsPermissions;
use Contao\CommentsBundle\Security\Voter\DefaultCommentsVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Strategy\PriorityStrategy;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

class DefaultCommentsVoterTest extends TestCase
{
    #[DataProvider('votesProvider')]
    public function testFallback(bool $isAdmin, int $sourceVote, bool $expected): void
    {
        $token = $this->createStub(TokenInterface::class);

        $roleDecisionManager = $this->createStub(AccessDecisionManagerInterface::class);
        $roleDecisionManager
            ->method('decide')
            ->willReturn($isAdmin)
        ;

        $sourceVoter = $this->createStub(VoterInterface::class);
        $sourceVoter
            ->method('vote')
            ->willReturn($sourceVote)
        ;

        $manager = new AccessDecisionManager(
            [$sourceVoter, new DefaultCommentsVoter($roleDecisionManager)],
            new PriorityStrategy(),
        );

        $this->assertSame(
            $expected,
            $manager->decide($token, [ContaoCommentsPermissions::USER_CAN_ACCESS_COMMENT], ['source' => 'tl_custom', 'parent' => 42]),
        );
    }

    public static function votesProvider(): iterable
    {
        yield 'unsupported source' => [false, VoterInterface::ACCESS_ABSTAIN, false];
        yield 'administrator with unsupported source' => [true, VoterInterface::ACCESS_ABSTAIN, true];
        yield 'source grants' => [false, VoterInterface::ACCESS_GRANTED, true];
        yield 'source denies' => [false, VoterInterface::ACCESS_DENIED, false];
        yield 'source denies administrator' => [true, VoterInterface::ACCESS_DENIED, false];
    }
}
