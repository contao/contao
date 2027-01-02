<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Asset;

use PHPUnit\Framework\TestCase;

class TableWizardStylesheetTest extends TestCase
{
    public function testTableWizardKeepsScrollingAndLeavesRoomForFocusOutline(): void
    {
        $css = file_get_contents(__DIR__.'/../../assets/styles/components/wizard.pcss');

        $this->assertIsString($css);

        preg_match('/#tl_tablewizard\s*\{([^}]*)\}/', $css, $matches);

        $this->assertArrayHasKey(1, $matches);

        // Keep the scroll container for wide tables...
        $this->assertMatchesRegularExpression('/overflow\s*:\s*auto/', $matches[1]);

        // ...and add inner padding so the focus outline of the leftmost cell is not clipped
        $this->assertMatchesRegularExpression('/padding-left\s*:\s*[1-9]/', $matches[1]);
    }
}
