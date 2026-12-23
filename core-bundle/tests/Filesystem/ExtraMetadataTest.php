<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Filesystem;

use Contao\CoreBundle\File\Metadata;
use Contao\CoreBundle\File\MetadataBag;
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Tests\TestCase;
use Contao\Image\ImportantPart;
use PHPUnit\Framework\Attributes\DataProvider;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

class ExtraMetadataTest extends TestCase
{
    public function testChangesDoNotAffectTheOriginal(): void
    {
        $part = new ImportantPart(x: 0.5, width: .5);

        $original = new ExtraMetadata(['importantPart' => $part, 'custom' => 42]);
        $updated = $original
            ->with('custom', 0)->without('importantPart')
        ;

        $this->assertSame($part, $original->getImportantPart());
        $this->assertSame(42, $original['custom']);
        $this->assertTrue(isset($updated['custom']));
        $this->assertFalse($updated->has('importantPart'));
        $this->assertNull($updated->getImportantPart());
        $this->assertSame(['custom' => 0], $updated->all());
    }

    public function testResolvesFallbackPerField(): void
    {
        $metadata = new ExtraMetadata(['custom' => 42])
            ->withLocalized('title', 'de', 'München')
            ->withLocalized('title', 'en', 'Munich')
            ->withLocalized('alt', 'en', 'Skyline')
        ;

        $resolved = $metadata->forLocale('de', 'en');

        $this->assertSame('München', $resolved->getTitle());
        $this->assertSame('Skyline', $resolved->getAlt());
        $this->assertSame(42, $resolved->get('custom'));
        $this->assertFalse($metadata->get('alt')->has('de'));
        $this->assertFalse($metadata->withoutLocalized('alt', 'en')->has('alt'));
    }

    public function testReplacesOnlySelectedTranslations(): void
    {
        $metadata = new ExtraMetadata(['rating' => 5], ['de'])
            ->withLocalized('title', 'en', 'Munich')
            ->withLocalized('alt', 'de', 'Skyline')
            ->withLocalized('credit', 'en', 'Alice')
        ;

        $updated = $metadata->withTranslations(
            ['de' => ['title' => 'München', 'credit' => 'Bob', 'caption' => 'Ignored']],
            ['title', 'alt'],
        );

        $this->assertSame(['de' => 'München'], $updated->get('title')->all());
        $this->assertSame('München', $updated->getDefault()->getTitle());
        $this->assertFalse($updated->has('alt'));
        $this->assertSame($metadata->get('credit'), $updated->get('credit'));
        $this->assertFalse($updated->has('caption'));
        $this->assertSame(5, $updated->get('rating'));
    }

    public function testEmptyFieldListPreservesAllTranslations(): void
    {
        $metadata = new ExtraMetadata()->withLocalized('title', 'en', 'Munich');

        $this->assertSame($metadata->all(), $metadata->withTranslations(['de' => ['title' => 'München']], [])->all());
        $this->assertSame([], $metadata->withTranslations([], ['title'])->all());
        $this->assertSame([], $metadata->withTranslations([])->all());
    }

    public static function provideDeprecatedKeys(): iterable
    {
        yield ['metadata', '5.5'];
        yield ['localized', '6.1'];
    }

    #[DataProvider('provideDeprecatedKeys')]
    public function testConvertsDeprecatedConstructorInput(string $key, string $version): void
    {
        $bag = new MetadataBag(['en' => new Metadata(['title' => 'Munich', 'uuid' => 'reference'])], ['de', 'en']);

        $this->expectUserDeprecationMessageMatches('/'.$version.'.*Using the key "'.$key.'" to set localized metadata is deprecated/');

        $metadata = new ExtraMetadata([$key => $bag, 'custom' => 42]);

        $this->assertSame('Munich', $metadata->getDefault()->getTitle());
        $this->assertSame(['en' => 'Munich'], $metadata->get('title')->all());
        $this->assertSame(42, $metadata->get('custom'));
        $this->assertArrayNotHasKey($key, $metadata->all());
        $this->assertFalse($metadata->has('uuid'));
    }

    #[DataProvider('provideDeprecatedKeys')]
    public function testDeprecatedKeyAccess(string $key, string $version): void
    {
        $metadata = new ExtraMetadata()->withLocalized('title', 'en', 'Munich');

        $this->expectUserDeprecationMessageMatches('/'.$version.'.*Using the key "'.$key.'" to get localized metadata is deprecated.*getDefault.*forLocale/');

        $this->assertSame('Munich', $metadata->get($key)->get('en')->getTitle());
    }

    public function testDeprecatedGetter(): void
    {
        $metadata = new ExtraMetadata()->withLocalized('title', 'en', 'Munich');

        $this->expectUserDeprecationMessageMatches('/ExtraMetadata::getLocalized\(\).*is deprecated/');

        $this->assertSame('Munich', $metadata->getLocalized()->get('en')->getTitle());
    }

    #[DataProvider('provideDeprecatedKeys')]
    public function testDeprecatedLocalizedAccessInTwig(string $key, string $version): void
    {
        $metadata = new ExtraMetadata([], ['de', 'en'])->withLocalized('title', 'en', 'Munich');
        $twig = new Environment(new ArrayLoader(['test' => '{{ metadata.'.$key.'.default.title }}']));

        $this->expectUserDeprecationMessageMatches('/'.$version.'.*Using the key "'.$key.'" to get localized metadata is deprecated/');

        $this->assertSame('Munich', $twig->render('test', ['metadata' => $metadata]));
    }

    public function testCannotOverwriteAnUnrelatedFieldWithATranslation(): void
    {
        $metadata = new ExtraMetadata(['custom' => 42]);

        $this->expectException(\LogicException::class);

        $metadata->withLocalized('custom', 'de', 'Text');
    }
}
