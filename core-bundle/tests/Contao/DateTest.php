<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Contao;

use Contao\CoreBundle\Tests\TestCase;
use Contao\Date;
use PHPUnit\Framework\Attributes\DataProvider;

class DateTest extends TestCase
{
    #[DataProvider('dateToUnixProvider')]
    public function testConvertsDatesToTimestamps(string $date, string $format, string $expected): void
    {
        $this->assertSame($expected, date('Y-m-d H:i', (new Date($date, $format))->tstamp));
    }

    public static function dateToUnixProvider(): iterable
    {
        yield ['2024-02-29', 'Y-m-d', '2024-02-29 00:00'];
        yield ['31.12.1999 23:59', 'd.m.Y H:i', '1999-12-31 23:59'];
        yield ['3/7/24 4:05 pm', 'n/j/y g:i a', '2024-03-07 16:05'];
        yield ['15.06.99', 'd.m.y', '1999-06-15 00:00'];
        yield ['15.06.69', 'd.m.y', '2069-06-15 00:00'];
        yield ['15.06.70', 'd.m.y', '1970-06-15 00:00'];
        yield ['01.01.00', 'd.m.y', '2000-01-01 00:00'];
        yield ['29.02.00', 'd.m.y', '2000-02-29 00:00'];
        yield ['12/31/00 11:30', 'm/d/y H:i', '2000-12-31 11:30'];
    }

    #[DataProvider('invalidDateProvider')]
    public function testRejectsInvalidDates(string $date, string $format): void
    {
        $this->expectException(\OutOfBoundsException::class);

        new Date($date, $format);
    }

    public static function invalidDateProvider(): iterable
    {
        yield ['2023-02-29', 'Y-m-d'];
        yield ['31.04.2024', 'd.m.Y'];
        yield ['29.02.01', 'd.m.y'];
        yield ['29.02.99', 'd.m.y'];
        yield ['30.02.00', 'd.m.y'];
    }
}
