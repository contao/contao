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

class ExtraMetadataTest extends TestCase
{
    public function testGetValues(): void
    {
        $data = [
            'foo' => 42,
            'localized' => new MetadataBag([
                'en' => new Metadata(['bar' => 'baz']),
            ]),
            'importantPart' => new ImportantPart(x: 0.5, width: .5),
        ];

        $extraMetadata = new ExtraMetadata($data);

        $this->assertSame(42, $extraMetadata->get('foo'));
        $this->assertSame(42, $extraMetadata['foo']);
        $this->assertTrue(isset($extraMetadata['foo']));

        $this->assertSame('baz', $extraMetadata->get('localized')->get('en')->get('bar'));
        $this->assertSame('baz', $extraMetadata->getLocalized()->get('en')->get('bar'));

        $this->assertSame(0.5, $extraMetadata->get('importantPart')->getX());
        $this->assertSame(0.5, $extraMetadata->getImportantPart()->getX());

        $this->assertNull($extraMetadata->get('non-existent'));
        $this->assertFalse(isset($extraMetadata['non-existent']));

        $this->assertSame($data, $extraMetadata->all());
    }

    public function testWithersPreserveTheOriginal(): void
    {
        $original = new ExtraMetadata(['rating' => 1, 'credit' => 'Alice']);
        $updated = $original
            ->with('rating', 0)->without('credit')
        ;

        $this->assertSame(['rating' => 1, 'credit' => 'Alice'], $original->all());
        $this->assertSame(['rating' => 0], $updated->all());
    }

    public function testLocalizedWithersPreserveOtherValuesAndDefaultLocales(): void
    {
        $original = new ExtraMetadata(['rating' => 1]);
        $original->setLocalized(new MetadataBag(
            ['en' => new Metadata(['uuid' => 'reference', 'title' => 'Munich', 'alt' => 'Skyline'])],
            ['de', 'en'],
        ));

        $updated = $original->withLocalized('title', 'de', 'München')->withoutLocalized('title', 'en');

        $this->assertSame('Munich', $original->getLocalized()->getDefault()->getTitle());
        $this->assertSame('München', $updated->getLocalized()->getDefault()->getTitle());
        $this->assertSame(['uuid' => 'reference', 'alt' => 'Skyline'], $updated->getLocalized()->get('en')->all());
        $this->assertSame(1, $updated->get('rating'));

        $updated = $updated->withoutLocalized('title', 'de')->withoutLocalized('alt', 'en');
        $this->assertTrue($updated->getLocalized()->empty());
    }

    public function testAddsTheFirstTranslation(): void
    {
        $original = new ExtraMetadata();
        $updated = $original->withLocalized('title', 'en', 'Munich');

        $this->assertNull($original->getLocalized());
        $this->assertSame('Munich', $updated->getLocalized()->get('en')->getTitle());
    }

    public function testWithoutRemovesAllTranslationsOfAField(): void
    {
        $metadata = (new ExtraMetadata())
            ->withLocalized('title', 'en', 'Munich')
            ->withLocalized('title', 'de', 'München')
            ->withLocalized('alt', 'de', 'Skyline')
        ;

        $updated = $metadata->without('title');

        $this->assertNull($updated->getLocalized()->get('en'));
        $this->assertSame(['alt' => 'Skyline'], $updated->getLocalized()->get('de')->all());
    }

    public function testCannotLocalizeAnExistingPlainField(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The field "rating" is not localized.');

        (new ExtraMetadata(['rating' => 1]))->withLocalized('rating', 'en', 2);
    }

    public function testSetLocalizedMetadata(): void
    {
        $extraMetadata = new ExtraMetadata(['foo' => 42]);
        $extraMetadata->setLocalized(new MetadataBag(['en' => new Metadata(['bar' => 'baz'])]));

        $this->assertSame(42, $extraMetadata->get('foo'));
        $this->assertSame('baz', $extraMetadata->getLocalized()->get('en')->get('bar'));
    }

    public function testTriggersDeprecationWhenInitializingWithMetadataKey(): void
    {
        $localizedMetadata = new MetadataBag([]);

        $this->expectUserDeprecationMessageMatches('/Using the key "metadata" to set localized metadata is deprecated/');

        $extraMetadata = new ExtraMetadata([
            'metadata' => $localizedMetadata,
        ]);

        $this->assertSame($localizedMetadata, $extraMetadata->getLocalized());
    }

    public function testTriggersDeprecationWhenAccessingMetadataKey(): void
    {
        $localizedMetadata = new MetadataBag([]);

        $extraMetadata = new ExtraMetadata([
            'localized' => $localizedMetadata,
        ]);

        $this->expectUserDeprecationMessageMatches('/Using the key "metadata" to get localized metadata is deprecated/');

        $this->assertSame($localizedMetadata, $extraMetadata->get('metadata'));
    }
}
