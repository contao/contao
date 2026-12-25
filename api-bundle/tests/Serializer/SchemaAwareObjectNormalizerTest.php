<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\ApiBundle\Tests\Serializer;

use Contao\ApiBundle\Serializer\SchemaAwareObjectNormalizer;
use Contao\ApiBundle\Serializer\VirtualFilesystemMetadataNormalizationHandler;
use Contao\CoreBundle\File\LocalizedValue;
use Contao\CoreBundle\File\TextTrack;
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\Image\ImportantPart;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;

final class SchemaAwareObjectNormalizerTest extends TestCase
{
    public function testSerializesAndDeserializesObjects(): void
    {
        $data = [
            'importantPart' => ['x' => 0.1, 'y' => 0.2, 'width' => 0.3, 'height' => 0.4],
            'textTrack' => ['sourceLanguage' => 'en', 'type' => 'subtitles'],
            'custom' => ['enabled' => true],
            'localized' => ['en' => ['title' => 'Example']],
        ];

        $normalizer = new SchemaAwareObjectNormalizer(new Validator(), [new VirtualFilesystemMetadataNormalizationHandler()]);
        $metadata = $normalizer->fromArray(ExtraMetadata::class, $data);

        $this->assertInstanceOf(ExtraMetadata::class, $metadata);
        $this->assertInstanceOf(LocalizedValue::class, $metadata->get('title'));
        $this->assertInstanceOf(ImportantPart::class, $metadata->getImportantPart());
        $this->assertInstanceOf(TextTrack::class, $metadata->getTextTrack());
        $this->assertSame($data, $normalizer->toArray($metadata));
        $this->assertSame('object', $normalizer->getJsonSchema(ExtraMetadata::class)['properties']['localized']['type']);
    }

    public function testOmitsUnsupportedNestedObjects(): void
    {
        $normalizer = new SchemaAwareObjectNormalizer(new Validator(), [new VirtualFilesystemMetadataNormalizationHandler()]);
        $metadata = new ExtraMetadata(['supported' => 'value', 'unsupported' => new \stdClass()]);

        $this->assertSame(['supported' => 'value'], $normalizer->toArray($metadata));
    }

    public function testOmitsTheEntireFieldIfOneTranslationCannotBeNormalized(): void
    {
        $normalizer = new SchemaAwareObjectNormalizer(new Validator(), [new VirtualFilesystemMetadataNormalizationHandler()]);

        $metadata = new ExtraMetadata()->withTranslations([
            'fr' => ['credit' => [], 'title' => 'Munich'],
            'en' => ['credit' => [new \stdClass()], 'title' => 'Munich'],
        ]);

        $this->assertSame(
            ['localized' => ['fr' => ['title' => 'Munich'], 'en' => ['title' => 'Munich']]],
            $normalizer->toArray($metadata),
        );
    }

    public function testRejectsUuidWhenDenormalizingLocalizedMetadata(): void
    {
        $normalizer = new SchemaAwareObjectNormalizer(new Validator(), [new VirtualFilesystemMetadataNormalizationHandler()]);

        $this->expectException(\InvalidArgumentException::class);

        $normalizer->fromArray(ExtraMetadata::class, [
            'localized' => ['en' => ['uuid' => '171bb68d-0094-4f6c-88f5-9b83c0d01521']],
        ]);
    }

    public function testRejectsUuidWhenDenormalizingExtraMetadata(): void
    {
        $normalizer = new SchemaAwareObjectNormalizer(new Validator(), [new VirtualFilesystemMetadataNormalizationHandler()]);

        $this->expectException(\InvalidArgumentException::class);

        $normalizer->fromArray(ExtraMetadata::class, ['uuid' => '171bb68d-0094-4f6c-88f5-9b83c0d01521']);
    }

    public function testRejectsNullUuidWhenDenormalizingExtraMetadata(): void
    {
        $normalizer = new SchemaAwareObjectNormalizer(new Validator(), [new VirtualFilesystemMetadataNormalizationHandler()]);

        $this->expectException(NotNormalizableValueException::class);

        $normalizer->fromArray(ExtraMetadata::class, ['uuid' => null]);
    }
}
