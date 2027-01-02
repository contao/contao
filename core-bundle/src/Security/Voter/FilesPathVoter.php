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

use Contao\CoreBundle\Filesystem\Reference\PathReference;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Bridges VFS permissions for "files" to the legacy file mount permissions.
 *
 * A PathReference contains a filesystem-relative path. Legacy voters expect
 * project-relative paths, so we prepend the upload path here. Once backend file
 * mounts are available relative to "files" and legacy voters have been phased
 * out, this voter can check the mounts directly.
 *
 * @internal
 *
 * @extends Voter<string, PathReference>
 */
class FilesPathVoter extends Voter
{
    private const PERMISSIONS = [
        ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH => ContaoCorePermissions::USER_CAN_ACCESS_PATH,
        ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_SUBPATH => ContaoCorePermissions::USER_CAN_ACCESS_SUBPATH,
    ];

    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
        private readonly string $uploadPath,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return isset(self::PERMISSIONS[$attribute]) && $subject instanceof PathReference && 'files' === $subject->identity;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, Vote|null $vote = null): bool
    {
        return $this->accessDecisionManager->decide($token, [self::PERMISSIONS[$attribute]], Path::join($this->uploadPath, $subject->path));
    }
}
