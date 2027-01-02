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
    public function testTableWizardDoesNotClipFocusOutlines(): void
    {
        $css = file_get_contents(__DIR__.'/../../assets/styles/components/wizard.pcss');

        $this->assertIsString($css);
        $this->assertMatchesRegularExpression('/#tl_tablewizard\s*\{[^}]*\}/', $css);

        preg_match('/#tl_tablewizard\s*\{([^}]*)\}/', $css, $matches);

        $this->assertStringContainsString('overflow: visible', $matches[1]);

        // No other table wizard rule may reintroduce a clipping overflow that would cut off the cell focus outline
        preg_match_all('/[#.]tl_tablewizard[^{]*\{([^}]*)\}/', $css, $rules);

        foreach ($rules[1] as $declarations) {
            $this->assertDoesNotMatchRegularExpression('/overflow\s*:\s*(hidden|auto|scroll|clip)/', $declarations);
        }
    }
}
