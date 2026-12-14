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

use Contao\Controller;
use Contao\CoreBundle\File\Metadata;
use Contao\CoreBundle\File\MetadataBag;
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Filesystem\FilesMetadataValidator;
use Contao\CoreBundle\Filesystem\MetadataUpdate;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Intl\Locales;
use Contao\CoreBundle\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Validation;
use Symfony\Contracts\Translation\TranslatorInterface;

class FilesMetadataValidatorTest extends TestCase
{
    protected function tearDown(): void
    {
        $this->resetStaticProperties([ConstraintValidator::class]);

        unset($GLOBALS['TL_DCA']);

        parent::tearDown();
    }

    #[DataProvider('provideInvalidMetadata')]
    public function testRejectsInvalidMetadata(string $field, mixed $value): void
    {
        $update = $this->createUpdate(['en' => [$field => $value]]);
        $violations = $this->createMetadataValidator()->validate($update);

        $this->assertCount(1, $violations);
        $this->assertSame('[en]['.$field.']', $violations[0]->getPropertyPath());
    }

    public static function provideInvalidMetadata(): iterable
    {
        yield 'license protocol' => ['license', 'javascript:alert(1)'];
        yield 'title length' => ['title', str_repeat('x', 256)];
        yield 'alt length' => ['alt', str_repeat('x', 256)];
        yield 'link length' => ['link', str_repeat('x', 2049)];
        yield 'license length' => ['license', 'https://example.com/'.str_repeat('x', 256)];
        yield 'custom rule' => ['custom', 'no'];
        yield 'custom empty value' => ['custom', ''];
        yield 'custom type' => ['custom', []];
    }

    public function testReportsAllInvalidFieldsAcrossLocales(): void
    {
        $metadata = [
            'en' => ['license' => 'javascript:alert(1)', 'title' => str_repeat('x', 256)],
            'de' => ['license' => [], 'alt' => null, 'other' => 'kept', 'custom' => 'invalid'],
        ];

        $violations = $this->createMetadataValidator()->validate($this->createUpdate($metadata));

        $this->assertCount(4, $violations);
        $this->assertSame('[en][title]', $violations[0]->getPropertyPath());
        $this->assertSame('Title (English) exceeds 255 characters.', $violations[0]->getMessage());
        $this->assertSame($violations[0]->getMessage(), $violations[0]->getMessageTemplate());
        $this->assertSame('255', (string) $violations[0]->getParameters()['{{ limit }}']);
        $this->assertSame(Assert\Length::TOO_LONG_ERROR, $violations[0]->getCode());
        $this->assertSame('[en][license]', $violations[1]->getPropertyPath());
        $this->assertSame('License URL (English) must be a URL.', $violations[1]->getMessage());
        $this->assertSame($violations[1]->getMessage(), $violations[1]->getMessageTemplate());
        $this->assertSame(Assert\Regex::REGEX_FAILED_ERROR, $violations[1]->getCode());
        $this->assertSame('[de][license]', $violations[2]->getPropertyPath());
        $this->assertSame('Invalid option value!', $violations[2]->getMessage());
        $this->assertSame(Assert\Type::INVALID_TYPE_ERROR, $violations[2]->getCode());
        $this->assertSame([], $violations[2]->getInvalidValue());
        $this->assertSame('[de][custom]', $violations[3]->getPropertyPath());
        $this->assertSame('custom (German) must match /^ok$/.', $violations[3]->getMessage());
    }

    public function testAcceptsValidMetadataWithoutChangingIt(): void
    {
        $metadata = [
            'en' => ['title' => str_repeat('ä', 255), 'license' => '{{link_url::123}}', 'custom' => 'ok'],
            'de' => ['license' => 'https://example.com/license', 'alt' => null],
        ];

        $update = $this->createUpdate($metadata);

        $this->assertCount(0, $this->createMetadataValidator()->validate($update));
        $this->assertSame($metadata, $update->proposed->getLocalizedValues());
    }

    public function testSkipsMissingAndUnchangedLocalizedMetadata(): void
    {
        $framework = $this->createMock(ContaoFramework::class);
        $framework
            ->expects($this->never())
            ->method('initialize')
        ;

        $validator = $this->createMetadataValidator($framework);
        $current = new ExtraMetadata(['localized' => new MetadataBag(['en' => new Metadata(['license' => 'invalid', 'uuid' => Uuid::v4()->toRfc4122()])])]);
        $proposed = new ExtraMetadata(['localized' => new MetadataBag(['en' => new Metadata(['license' => 'invalid'])])]);

        $this->assertCount(0, $validator->validate(new MetadataUpdate('image.jpg', $current, $proposed)));
        $this->assertCount(0, $validator->validate(new MetadataUpdate('image.jpg', $current, new ExtraMetadata())));
    }

    public function testLoadsLegacyFieldsFromTheFilesDca(): void
    {
        $controller = $this->createAdapterMock(['loadDataContainer']);
        $controller
            ->expects($this->once())
            ->method('loadDataContainer')
            ->with('tl_files')
            ->willReturnCallback(
                static function (): void {
                    $GLOBALS['TL_DCA']['tl_files']['fields']['meta']['eval']['metaFields'] = ['credit'];
                },
            )
        ;

        $validator = $this->createMetadataValidator($this->createContaoFrameworkStub([Controller::class => $controller]));
        $metadata = ['en' => ['credit' => []]];

        $this->assertCount(1, $validator->validate($this->createUpdate($metadata)));
    }

    public function testCombinesRegisteredAndLegacyConstraints(): void
    {
        $GLOBALS['TL_DCA']['tl_files']['fields']['meta']['eval']['metaFields'] = ['title' => 'maxlength="3"'];
        $update = $this->createUpdate(['en' => ['title' => 'abcd', 'license' => 'invalid']]);

        $this->expectUserDeprecationMessage('Since contao/core-bundle 6.1: Deriving file metadata constraints from "tl_files" metaFields is deprecated. Register Symfony constraints with "contao.filesystem.files_metadata_validator" instead.');

        $violations = $this->createMetadataValidator()->validate($update);

        $this->assertCount(2, $violations);
        $this->assertSame('[en][title]', $violations[0]->getPropertyPath());
        $this->assertSame('[en][license]', $violations[1]->getPropertyPath());
    }

    private function createUpdate(array $metadata): MetadataUpdate
    {
        $localized = new MetadataBag(array_map(static fn (array $values) => new Metadata($values), $metadata));

        return new MetadataUpdate('image.jpg', new ExtraMetadata(), new ExtraMetadata(['localized' => $localized]));
    }

    public function testMatchingHtmlLimitsDoNotTriggerLegacyValidation(): void
    {
        $GLOBALS['TL_DCA']['tl_files']['fields']['meta']['eval']['metaFields'] = [
            'title' => 'maxlength="255"',
            'alt' => 'maxlength="255"',
            'link' => ['attributes' => 'maxlength="2048"'],
            'license' => ['attributes' => 'maxlength="255"'],
        ];

        $violations = $this->createMetadataValidator()->validate($this->createUpdate(['en' => ['title' => str_repeat('x', 256)]]));

        $this->assertCount(1, $violations);
        $this->assertSame(Assert\Length::TOO_LONG_ERROR, $violations[0]->getCode());
    }

    #[DataProvider('provideLegacyRules')]
    public function testLegacyRulesAreDeprecatedAndDoNotLeakBetweenCalls(array|string $config, string $value, string $message): void
    {
        $validator = $this->createMetadataValidator();
        $metadata = ['en' => ['title' => $value]];

        $this->expectUserDeprecationMessage('Since contao/core-bundle 6.1: Deriving file metadata constraints from "tl_files" metaFields is deprecated. Register Symfony constraints with "contao.filesystem.files_metadata_validator" instead.');

        $GLOBALS['TL_DCA']['tl_files']['fields']['meta']['eval']['metaFields'] = ['title' => $config];
        $violations = $validator->validate($this->createUpdate($metadata));
        unset($GLOBALS['TL_DCA']['tl_files']['fields']['meta']['eval']['metaFields']);

        $this->assertCount(1, $violations);
        $this->assertSame($message, $violations[0]->getMessage());
        $this->assertCount(0, $validator->validate($this->createUpdate($metadata)));
        $this->assertCount(1, $validator->validate($this->createUpdate(['en' => ['title' => str_repeat('x', 256)]])));
    }

    public static function provideLegacyRules(): iterable
    {
        yield 'maxlength' => ['maxlength="3"', 'abcd', 'Title (English) exceeds 3 characters.'];
        yield 'pattern' => [['rgxp' => '/^ok$/'], 'other', 'Title (English) must match /^ok$/.'];
        yield 'empty string and custom message' => [['rgxp' => '/^ok$/', 'rgxpErrMsg' => '%s (%s) is invalid.'], '', 'Title (English) is invalid.'];
    }

    public function testLegacyRulesCannotWeakenRegisteredConstraints(): void
    {
        $validator = $this->createMetadataValidator();
        $GLOBALS['TL_DCA']['tl_files']['fields']['meta']['eval']['metaFields'] = ['license' => ['rgxp' => '/.*/', 'attributes' => 'maxlength="999"']];

        $this->expectUserDeprecationMessage('Since contao/core-bundle 6.1: Deriving file metadata constraints from "tl_files" metaFields is deprecated. Register Symfony constraints with "contao.filesystem.files_metadata_validator" instead.');

        $violations = $validator->validate($this->createUpdate(['en' => ['license' => 'invalid'], 'de' => ['license' => 'https://'.str_repeat('x', 256)]]));

        $this->assertCount(2, $violations);
        $this->assertSame(Assert\Regex::REGEX_FAILED_ERROR, $violations[0]->getCode());
        $this->assertSame(Assert\Length::TOO_LONG_ERROR, $violations[1]->getCode());
    }

    public function testMissingRegisteredFieldsAreValidatedAsNullPerLocale(): void
    {
        $validator = $this->createMetadataValidator();
        $validator->addField('credit', new Assert\NotBlank());
        $validator->addField('source', new Assert\NotNull());

        $update = $this->createUpdate(['en' => ['source' => 'Archive'], 'de' => ['credit' => 'Author']]);
        $violations = $validator->validate($update);

        $this->assertCount(2, $violations);
        $this->assertSame('[en][credit]', $violations[0]->getPropertyPath());
        $this->assertSame(Assert\NotBlank::IS_BLANK_ERROR, $violations[0]->getCode());
        $this->assertSame('[de][source]', $violations[1]->getPropertyPath());
        $this->assertSame(Assert\NotNull::IS_NULL_ERROR, $violations[1]->getCode());
        $this->assertArrayNotHasKey('credit', $update->proposed->getLocalizedValues()['en']);
    }

    public function testAdditionalConstraintsCanBeRegisteredWithoutADca(): void
    {
        $validator = $this->createMetadataValidator();
        $validator->addField('credit', new Assert\Choice(choices: ['a', 'b']));

        $validator->addField('credit', new Assert\NotNull());

        $violations = $validator->validate($this->createUpdate(['en' => ['credit' => 'other'], 'de' => ['credit' => null]]));

        $this->assertCount(2, $violations);
        $this->assertSame('[en][credit]', $violations[0]->getPropertyPath());
        $this->assertSame(Assert\Choice::NO_SUCH_CHOICE_ERROR, $violations[0]->getCode());
        $this->assertSame(Assert\NotNull::IS_NULL_ERROR, $violations[1]->getCode());
    }

    private function createMetadataValidator(ContaoFramework|null $framework = null): FilesMetadataValidator
    {
        $locales = $this->createStub(Locales::class);
        $locales
            ->method('getDisplayNames')
            ->willReturn(['en' => 'English', 'de' => 'German'])
        ;

        $translator = $this->createStub(TranslatorInterface::class);
        $translator
            ->method('trans')
            ->willReturnCallback(static fn (string $id, array $parameters): string => match ($id) {
                'MSC.aw_title' => 'Title',
                'MSC.aw_license' => 'License URL',
                'ERR.invalid' => 'Invalid option value!',
                'ERR.maxlength' => vsprintf('%s exceeds %d characters.', $parameters),
                'tl_files.licenseRgxpError' => '%s (%s) must be a URL.',
                'tl_files.metaRgxpError' => '%s (%s) must match %s.',
                default => $id,
            })
        ;

        $validator = FilesMetadataValidator::createWithDefaults(
            Validation::createValidator(),
            $translator,
            $locales,
            $framework ?? $this->createContaoFrameworkStub([Controller::class => $this->createAdapterStub(['loadDataContainer'])]),
        );
        $validator->addField('custom', new Assert\NotBlank(allowNull: true), new Assert\Regex('/^ok$/', message: 'tl_files.metaRgxpError'));

        return $validator;
    }
}
