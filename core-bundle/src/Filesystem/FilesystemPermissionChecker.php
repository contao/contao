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

use Contao\CoreBundle\Exception\AccessDeniedException;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

/**
 * @experimental
 */
final readonly class FilesystemPermissionChecker
{
    public function __construct(
        private Security $security,
        public string $identity,
        private UserInterface|null $user = null,
    ) {
        if ('' === $identity) {
            throw new \InvalidArgumentException('The filesystem identity cannot be empty.');
        }
    }

    public function isGranted(string $attribute, mixed $subject = null): bool
    {
        return $this->user
            ? $this->security->isGrantedForUser($this->user, $attribute, $subject)
            : $this->security->isGranted($attribute, $subject);
    }

    public function denyAccessUnlessGranted(string $attribute, mixed $subject = null, Uuid|string|null $location = null): void
    {
        if (!$this->isGranted($attribute, $subject)) {
            $this->denyAccess($attribute, $location);
        }
    }

    /**
     * @internal
     */
    public function denyAccess(string $attribute, Uuid|string|null $location): never
    {
        $permission = array_flip(new \ReflectionClass(ContaoCorePermissions::class)->getConstants())[$attribute];
        $action = strtolower(str_replace(['FILESYSTEM_', '_'], ['', ' '], substr($permission, 9)));

        // Use the original location so the exception does not reveal the path behind a
        // denied UUID.
        $message = null === $location
            ? \sprintf('Access denied to %s.', $action)
            : \sprintf('Access denied to %s at location "%s".', $action, $location);

        $exception = new AccessDeniedException($message);
        $exception->setAttributes($attribute);
        $exception->setSubject($location);

        throw $exception;
    }
}
