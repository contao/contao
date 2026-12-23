<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Config\Dumper;

use Contao\CoreBundle\Config\Dumper\FileCombiner;
use Contao\CoreBundle\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Config\Loader\LoaderInterface;

class FileCombinerTest extends TestCase
{
    public function testCustomHeaderLeavesTheOriginalCombinerUnchanged(): void
    {
        $combiner = new FileCombiner($this->createStub(LoaderInterface::class));
        $custom = $combiner->withHeader("<?php\n// Custom header\n");

        $this->assertSame("<?php\n// Custom header\n", $custom->combine([], 'cache.php'));
        $this->assertSame("<?php\n", $combiner->combine([], 'cache.php'));
    }

    public function testRejectsInvalidHeaders(): void
    {
        $combiner = new FileCombiner($this->createStub(LoaderInterface::class));

        $this->expectException(\InvalidArgumentException::class);

        $combiner->withHeader('No opening PHP tag');
    }

    public function testPassesTheTypeToTheLoader(): void
    {
        $loader = $this->createMock(LoaderInterface::class);
        $loader
            ->expects($this->once())
            ->method('load')
            ->with('/project/dca/test.php', 'namespaced')
            ->willReturn('namespace Example {}')
        ;

        $content = new FileCombiner($loader)->combine('/project/dca/test.php', '/project/cache/test.php', 'namespaced');

        $this->assertStringContainsString("// START of file: ../dca/test.php\nnamespace Example {}\n", $content);
    }

    #[DataProvider('provideSourceContents')]
    public function testIndexesMultipleSources(string $first, string $second): void
    {
        $loader = $this->createStub(LoaderInterface::class);
        $loader
            ->method('load')
            ->willReturnMap([
                ['first.php', null, $first],
                ['empty.php', null, ''],
                ['second.php', null, $second],
            ])
        ;

        $expected = <<<'PHP'
            <?php

            /*
             * Source files (line ranges in this cache file):
             * 9-9: first.php
             * 13-13: second.php
             */

            // START of file: first.php
            echo 'first';
            // END of file: first.php

            // START of file: second.php
            echo 'second';
            // END of file: second.php
            PHP;

        $content = new FileCombiner($loader)->combine(['first.php', 'empty.php', 'second.php'], 'test.php');

        $this->assertSame($expected."\n", $content);
    }

    public static function provideSourceContents(): iterable
    {
        yield 'with trailing newlines' => ["\necho 'first';\n", "echo 'second';\n"];
        yield 'without trailing newlines' => ["\necho 'first';", "echo 'second';"];
    }
}
