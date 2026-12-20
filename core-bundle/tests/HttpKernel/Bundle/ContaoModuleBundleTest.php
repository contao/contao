<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\HttpKernel\Bundle;

use Contao\CoreBundle\HttpKernel\Bundle\ContaoModuleBundle;
use Contao\CoreBundle\Tests\TestCase;
use Symfony\Component\Filesystem\Path;

class ContaoModuleBundleTest extends TestCase
{
    public function testReturnsTheModulePath(): void
    {
        $this->expectUserDeprecationMessageMatches('/Using the legacy module "foobar" is deprecated/');

        $bundle = new ContaoModuleBundle('foobar', Path::normalize($this->getFixturesDir()));

        $this->assertSame(Path::normalize($this->getFixturesDir()).'/system/modules/foobar', $bundle->getPath());
    }

    public function testFailsIfTheModuleFolderDoesNotExist(): void
    {
        $this->expectUserDeprecationMessageMatches('/Using the legacy module "invalid" is deprecated/');
        $this->expectException('LogicException');

        new ContaoModuleBundle('invalid', $this->getFixturesDir());
    }
}
