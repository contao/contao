<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Security\Voter;

use Contao\BackendUser;
use Contao\CoreBundle\Filesystem\MetadataUpdate;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Supplies the default decision after integration-specific metadata voters abstain.
 *
 * @extends Voter<string, MetadataUpdate>
 */
class FilesystemMetadataVoter extends Voter
{
    protected function supports(string $attribute, mixed $subject): bool
    {
        return ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA === $attribute && $subject instanceof MetadataUpdate;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, Vote|null $vote = null): bool
    {
        return $token->getUser() instanceof BackendUser;
    }
}
