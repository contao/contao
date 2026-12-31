<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Security\Voter\DataContainer;

use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\DataContainer\CreateAction;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use Contao\CoreBundle\Security\User\ImplicitAdminUsers;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\CacheableVoterInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;

/**
 * @internal
 */
class UserImplicitAdminVoter implements CacheableVoterInterface
{
    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
        private readonly ImplicitAdminUsers $implicitAdminUsers,
    ) {
    }

    public function supportsAttribute(string $attribute): bool
    {
        return \in_array($attribute, [ContaoCorePermissions::DC_PREFIX.'tl_user', ContaoCorePermissions::DC_PREFIX.'tl_user_group'], true);
    }

    public function supportsType(string $subjectType): bool
    {
        return \in_array($subjectType, [CreateAction::class, UpdateAction::class], true);
    }

    public function vote(TokenInterface $token, mixed $subject, array $attributes, Vote|null $vote = null): int
    {
        if (!$subject instanceof CreateAction && !$subject instanceof UpdateAction) {
            return self::ACCESS_ABSTAIN;
        }

        $current = $subject instanceof UpdateAction ? $subject->getCurrent() : null;

        foreach ($subject->getNew() ?? [] as $field => $newValue) {
            if (
                $this->implicitAdminUsers->getNewlyGrantedValues($field, $current[$field] ?? null, $newValue)
                && !$this->accessDecisionManager->decide($token, ['ROLE_ADMIN'])
            ) {
                return self::ACCESS_DENIED;
            }
        }

        return self::ACCESS_ABSTAIN;
    }
}
