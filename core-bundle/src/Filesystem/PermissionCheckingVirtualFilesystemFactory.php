<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Filesystem;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * @experimental
 */
class PermissionCheckingVirtualFilesystemFactory
{
    public function __construct(
        private readonly VirtualFilesystemRegistry $registry,
        private readonly Security $security,
    ) {
    }

    public function create(string $identifier, UserInterface|null $user = null): PermissionCheckingVirtualFilesystem
    {
        $prefix = $this->registry->getPrefix($identifier);

        return $this->createForStorage($this->registry->get($identifier), $prefix, $user);
    }

    public function createForStorage(VirtualFilesystemInterface $storage, string $prefix, UserInterface|null $user = null): PermissionCheckingVirtualFilesystem
    {
        return new PermissionCheckingVirtualFilesystem($storage, $this->security, $user, $prefix);
    }
}
