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

use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataChangeSet;
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Filesystem\FilesMetadataValidator;
use Contao\CoreBundle\Filesystem\Reference\PathReference;
use Contao\CoreBundle\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Validation;

class FilesMetadataValidatorTest extends TestCase
{
    private FilesMetadataValidator $validator;
    private PathReference $path;

    protected function setUp(): void
    {
        parent::setUp();

        $this->validator = FilesMetadataValidator::createWithDefaults(Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator());
        $this->path = new PathReference('files', 'image.jpg');
    }

    protected function tearDown(): void
    {
        $this->resetStaticProperties([ConstraintValidator::class]);

        parent::tearDown();
    }

    #[DataProvider('provideInvalidMetadata')]
    public function testRejectsInvalidMetadata(string $field, mixed $value, string $code): void
    {
        $metadata = new ExtraMetadata()->withLocalized($field, 'en', $value);
        $violations = $this->validator->validate($this->path, new MetadataChangeSet(new ExtraMetadata(), $metadata));

        $this->assertCount(1, $violations);
        $this->assertSame('['.$field.'][en]', $violations[0]->getPropertyPath());
        $this->assertSame($code, $violations[0]->getCode());
        $this->assertSame($value, $violations[0]->getInvalidValue());
    }

    public static function provideInvalidMetadata(): iterable
    {
        yield 'license protocol' => ['license', 'javascript:alert(1)', Assert\Regex::REGEX_FAILED_ERROR];
        yield 'title length' => ['title', str_repeat('x', 256), Assert\Length::TOO_LONG_ERROR];
        yield 'alt length' => ['alt', str_repeat('x', 256), Assert\Length::TOO_LONG_ERROR];
        yield 'link length' => ['link', str_repeat('x', 2049), Assert\Length::TOO_LONG_ERROR];
        yield 'license length' => ['license', 'https://example.com/'.str_repeat('x', 256), Assert\Length::TOO_LONG_ERROR];
        yield 'license type' => ['license', [], Assert\Type::INVALID_TYPE_ERROR];
        yield 'caption type' => ['caption', false, Assert\Type::INVALID_TYPE_ERROR];
        yield 'description type' => ['description', 123, Assert\Type::INVALID_TYPE_ERROR];
    }

    public function testAcceptsValidMetadata(): void
    {
        $metadata = new ExtraMetadata()->withTranslations([
            'en' => ['title' => str_repeat('ä', 255), 'license' => '{{link_url::123}}'],
            'de' => ['license' => 'https://example.com/license', 'alt' => null],
            'fr' => ['license' => '', 'link' => str_repeat('x', 2048)],
        ]);

        $this->assertCount(0, $this->validator->validate($this->path, new MetadataChangeSet(new ExtraMetadata(), $metadata)));
    }

    public function testValidatesOnlyChangedTranslations(): void
    {
        $before = new ExtraMetadata()->withTranslations([
            'en' => ['license' => 'invalid', 'title' => 'Title'],
            'de' => ['license' => 'invalid', 'alt' => str_repeat('x', 256)],
        ]);

        $after = $before->withLocalized('license', 'en', 'still invalid')->withLocalized('title', 'fr', str_repeat('x', 256));

        $violations = $this->validator->validate($this->path, new MetadataChangeSet($before, $after));

        $this->assertCount(2, $violations);
        $this->assertSame('[license][en]', $violations[0]->getPropertyPath());
        $this->assertSame('[title][fr]', $violations[1]->getPropertyPath());
    }

    public function testDistinguishesExplicitNullFromDeletion(): void
    {
        $this->validator->addField('title', new Assert\NotNull());
        $this->validator->addField('rating', new Assert\NotNull());

        $before = new ExtraMetadata(['rating' => 3])->withLocalized('title', 'en', 'Title');
        $after = new ExtraMetadata(['rating' => null])->withLocalized('title', 'en', null);
        $violations = $this->validator->validate($this->path, new MetadataChangeSet($before, $after));

        $this->assertCount(2, $violations);
        $this->assertSame('[rating]', $violations[0]->getPropertyPath());
        $this->assertSame('[title][en]', $violations[1]->getPropertyPath());
        $this->assertCount(0, $this->validator->validate($this->path, new MetadataChangeSet($before, new ExtraMetadata())));
    }

    public function testValidatesEachTranslationOfTheSameValueObject(): void
    {
        $this->validator->addField('credit', new Assert\Valid());

        $credit = new class {
            #[Assert\NotBlank]
            public string $name = '';
        };

        $metadata = new ExtraMetadata()->withLocalized('credit', 'en', $credit)->withLocalized('credit', 'de', $credit);
        $violations = $this->validator->validate($this->path, new MetadataChangeSet(new ExtraMetadata(), $metadata));

        $this->assertCount(2, $violations);
        $this->assertSame('[credit][en].name', $violations[0]->getPropertyPath());
        $this->assertSame('[credit][de].name', $violations[1]->getPropertyPath());
    }
}
