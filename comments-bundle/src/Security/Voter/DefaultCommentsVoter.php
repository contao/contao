<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CommentsBundle\Security\Voter;

use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;

class DefaultCommentsVoter extends AbstractCommentsVoter
{
    protected function supportsSource(string $source): bool
    {
        return true;
    }

    protected function hasAccess(TokenInterface $token, string $source, int $parent): bool
    {
        // Backwards compatibility: Will return true in Contao 7 to allow all sources by
        // default unless another voter denies access.
        return false;
    }
}
