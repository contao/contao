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
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataChangeSet;
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Filesystem\FilesMetadataValidator;
use Contao\CoreBundle\Filesystem\LegacyMetadataConstraints;
use Contao\CoreBundle\Filesystem\Reference\PathReference;
use Contao\CoreBundle\Intl\Locales;
use Contao\CoreBundle\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validation;
use Symfony\Contracts\Translation\TranslatorInterface;

class LegacyMetadataConstraintsTest extends TestCase
{
    private FilesMetadataValidator $validator;

    protected function setUp(): void
    {
        parent::setUp();

        $locales = $this->createStub(Locales::class);
        $locales
            ->method('getDisplayNames')
            ->willReturn(['en' => 'English'])
        ;

        $translator = $this->createStub(TranslatorInterface::class);
        $translator
            ->method('trans')
            ->willReturnCallback(static fn (string $id, array $parameters): string => match ($id) {
                'MSC.aw_title' => 'Title',
                'ERR.maxlength' => vsprintf('%s exceeds %d characters.', $parameters),
                'tl_files.metaRgxpError' => '%s (%s) must match %s.',
                default => $id,
            })
        ;

        $framework = $this->createContaoFrameworkStub([Controller::class => $this->createAdapterStub(['loadDataContainer'])]);
        $this->validator = FilesMetadataValidator::createWithDefaults(Validation::createValidator(), new LegacyMetadataConstraints($framework, $translator, $locales));
    }

    protected function tearDown(): void
    {
        $this->resetStaticProperties([ConstraintValidator::class]);
        unset($GLOBALS['TL_DCA']);

        parent::tearDown();
    }

    public function testMatchingRulesDoNotTriggerDeprecationsOrDuplicateViolations(): void
    {
        $GLOBALS['TL_DCA']['tl_files']['fields']['meta']['eval']['metaFields'] = [
            'title' => 'maxlength="255"',
            'license' => ['attributes' => 'maxlength="255"', 'rgxp' => '#(^$|^{{link_url::.+$|^https?://.+$)#'],
            'credit' => 'maxlength="3"',
        ];

        $this->validator->addField('credit', new Assert\Length(max: 3));

        $violations = $this->validate(['title' => str_repeat('x', 256), 'license' => 'invalid', 'credit' => 'abcd']);

        $this->assertCount(3, $violations);
    }

    public function testMatchingRegexStillRejectsEmptyStrings(): void
    {
        $GLOBALS['TL_DCA']['tl_files']['fields']['meta']['eval']['metaFields'] = ['credit' => ['rgxp' => '/^ok$/', 'rgxpErrMsg' => 'Invalid credit.']];
        $this->validator->addField('credit', new Assert\Regex('/^ok$/'));

        $violations = $this->validate(['credit' => '']);

        $this->assertCount(1, $violations);
        $this->assertSame('Invalid credit.', $violations[0]->getMessage());
        $this->assertCount(0, $this->validate(['credit' => null]));
    }

    public function testMatchingLengthStillRequiresAString(): void
    {
        $GLOBALS['TL_DCA']['tl_files']['fields']['meta']['eval']['metaFields'] = ['credit' => 'maxlength="3"'];
        $this->validator->addField('credit', new Assert\Length(max: 3));

        $violations = $this->validate(['credit' => 42]);

        $this->assertCount(1, $violations);
        $this->assertSame(Assert\Type::INVALID_TYPE_ERROR, $violations[0]->getCode());
        $this->assertCount(0, $this->validate(['credit' => '42']));
    }

    public function testMatchingLengthWithNormalizerDoesNotBypassTheOriginalLimit(): void
    {
        $GLOBALS['TL_DCA']['tl_files']['fields']['meta']['eval']['metaFields'] = ['credit' => 'maxlength="3"'];
        $this->validator->addField('credit', new Assert\Length(max: 3, normalizer: 'trim'));

        $violations = $this->validate(['credit' => ' ABC ']);

        $this->assertCount(1, $violations);
        $this->assertSame(Assert\Length::TOO_LONG_ERROR, $violations[0]->getCode());
    }

    #[DataProvider('provideLegacyRules')]
    public function testLegacyRulesAreDeprecatedAndDoNotLeakBetweenCalls(array|string $config, string $value, string $message): void
    {
        $this->expectUserDeprecationMessageMatches('/6.1.*Deriving file metadata constraints.*deprecated/');

        $GLOBALS['TL_DCA']['tl_files']['fields']['meta']['eval']['metaFields'] = ['title' => $config];
        $violations = $this->validate(['title' => $value]);
        unset($GLOBALS['TL_DCA']['tl_files']['fields']['meta']['eval']['metaFields']);

        $this->assertCount(1, $violations);
        $this->assertSame('[title][en]', $violations[0]->getPropertyPath());
        $this->assertSame($message, $violations[0]->getMessage());
        $this->assertCount(0, $this->validate(['title' => $value]));
        $this->assertCount(1, $this->validate(['title' => str_repeat('x', 256)]));
    }

    public static function provideLegacyRules(): iterable
    {
        yield 'maxlength' => ['maxlength="3"', 'abcd', 'Title (English) exceeds 3 characters.'];
        yield 'attributes' => [['attributes' => 'class="test" MAXLENGTH = 3'], 'abcd', 'Title (English) exceeds 3 characters.'];
        yield 'pattern' => [['rgxp' => '/^ok$/'], 'other', 'Title (English) must match /^ok$/.'];
        yield 'empty string and custom message' => [['rgxp' => '/^ok$/', 'rgxpErrMsg' => '%s (%s) is invalid.'], '', 'Title (English) is invalid.'];
    }

    public function testReportsOnlyOneViolationWhenBothLimitsAreExceeded(): void
    {
        $GLOBALS['TL_DCA']['tl_files']['fields']['meta']['eval']['metaFields'] = ['title' => 'maxlength="3"'];
        $this->expectUserDeprecationMessageMatches('/6.1.*Deriving file metadata constraints.*deprecated/');

        $this->assertCount(1, $this->validate(['title' => str_repeat('x', 256)]));
    }

    public function testLegacyRulesCannotWeakenRegisteredConstraints(): void
    {
        $GLOBALS['TL_DCA']['tl_files']['fields']['meta']['eval']['metaFields'] = ['license' => ['rgxp' => '/.*/', 'attributes' => 'maxlength="999"']];
        $this->expectUserDeprecationMessageMatches('/6.1.*Deriving file metadata constraints.*deprecated/');

        $violations = $this->validate(['license' => 'invalid']);

        $this->assertCount(1, $violations);
        $this->assertSame(Assert\Regex::REGEX_FAILED_ERROR, $violations[0]->getCode());
    }

    public function testListStyleFieldsAreStrings(): void
    {
        $GLOBALS['TL_DCA']['tl_files']['fields']['meta']['eval']['metaFields'] = ['credit'];

        $violations = $this->validate(['credit' => []]);

        $this->assertCount(1, $violations);
        $this->assertSame(Assert\Type::INVALID_TYPE_ERROR, $violations[0]->getCode());
    }

    public function testIgnoresUnchangedAndDeletedTranslationsAndNonLocalizedValues(): void
    {
        $GLOBALS['TL_DCA']['tl_files']['fields']['meta']['eval']['metaFields'] = ['title' => 'maxlength="3"', 'rating' => 'maxlength="1"'];

        $before = new ExtraMetadata()->withLocalized('title', 'en', 'Title')->withLocalized('title', 'de', 'Titel');
        $after = $before->withoutLocalized('title', 'de')
            ->with('rating', 123)
        ;

        $this->assertCount(0, $this->validator->validate(new PathReference('files', 'a.jpg'), new MetadataChangeSet($before, $after)));
    }

    private function validate(array $values): ConstraintViolationListInterface
    {
        $metadata = new ExtraMetadata()->withTranslations(['en' => $values]);

        return $this->validator->validate(new PathReference('files', 'a.jpg'), new MetadataChangeSet(new ExtraMetadata(), $metadata));
    }
}
