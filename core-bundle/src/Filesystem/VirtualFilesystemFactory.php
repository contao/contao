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

use Contao\CoreBundle\File\MetadataLocaleProvider;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsManager;

/**
 * @experimental
 */
class VirtualFilesystemFactory
{
    /**
     * @internal
     */
    public function __construct(
        private readonly MountManager $mountManager,
        private readonly DbafsManager $dbafsManager,
        private readonly MetadataLocaleProvider $localeProvider,
    ) {
    }

    public function __invoke(string $prefix = '', bool $readonly = false, FilesystemPermissionChecker|null $permissionChecker = null): VirtualFilesystem
    {
        return new VirtualFilesystem($this->mountManager, $this->dbafsManager, $prefix, $readonly, $this->localeProvider, $permissionChecker);
    }
}
