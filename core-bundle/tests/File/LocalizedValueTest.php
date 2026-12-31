<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\File;

use Contao\CoreBundle\File\LocalizedValue;
use Contao\CoreBundle\Tests\TestCase;

class LocalizedValueTest extends TestCase
{
    public function testExplicitEmptyValuesPreventFallback(): void
    {
        $value = new LocalizedValue(['de' => '', 'en' => 'Skyline']);

        $this->assertSame('', $value->get('de', 'en'));
        $this->assertSame('Skyline', $value->get('fr', 'en'));
        $this->assertNull($value->get('fr'));
    }

    public function testImmutableObjectTranslations(): void
    {
        $date = new \DateTimeImmutable();

        $original = new LocalizedValue(['de' => $date]);
        $updated = $original
            ->with('en', $date)->without('de')
        ;

        $this->assertSame(['de' => $date], $original->all());
        $this->assertSame(['en' => $date], $updated->all());
    }
}
