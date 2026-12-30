<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\HttpKernel\Bundle;

use Symfony\Component\Filesystem\Path;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Allows registering legacy Contao modules as bundle.
 *
 * @deprecated Deprecated since Contao 6.0, to be removed in Contao 7.
 */
final class ContaoModuleBundle extends Bundle
{
    /**
     * Sets the module name and application root directory.
     */
    public function __construct(string $name, string $projectDir)
    {
        trigger_deprecation('contao/core-bundle', '6.0', 'Using the legacy module "%s" is deprecated and will no longer work in Contao 7. Use a bundle instead.', $name);

        $this->name = $name;
        $this->path = Path::join($projectDir, 'system/modules', $this->name);

        if (!is_dir($this->path)) {
            throw new \LogicException(\sprintf('The module folder "system/modules/%s" does not exist.', $this->name));
        }
    }
}
