<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Filesystem\Dbafs;

use Contao\CoreBundle\Filesystem\Dbafs\DbafsChangeEvent;
use Contao\CoreBundle\Tests\TestCase;

class DbafsChangeEventTest extends TestCase
{
    public function testExposesRelativePaths(): void
    {
        $event = new DbafsChangeEvent([], [['path' => 'documents/example.txt']], []);

        $this->assertSame(['documents/example.txt'], $event->getAffectedPaths());
    }
}
