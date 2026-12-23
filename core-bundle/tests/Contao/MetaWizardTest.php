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

use Contao\Controller;
use Contao\CoreBundle\Filesystem\CompositeMetadataValidator;
use Contao\CoreBundle\Filesystem\FilesMetadataValidator;
use Contao\CoreBundle\Filesystem\MetadataUpdate;
use Contao\CoreBundle\Filesystem\MetadataValidatorInterface;
use Contao\CoreBundle\Filesystem\MetaWizardValidator;
use Contao\CoreBundle\Intl\Locales;
use Contao\CoreBundle\Tests\TestCase;
use Contao\MetaWizard;
use Contao\System;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Validation;
use Symfony\Contracts\Translation\TranslatorInterface;

class MetaWizardTest extends TestCase
{
    protected function tearDown(): void
    {
        $this->resetStaticProperties([System::class, ConstraintValidator::class]);

        unset($GLOBALS['TL_DCA']);

        parent::tearDown();
    }

    public function testOtherTablesKeepTheirOwnPatterns(): void
    {
        $locales = $this->createStub(Locales::class);
        $locales
            ->method('getDisplayNames')
            ->willReturn(['en' => 'English'])
        ;

        $container = new ContainerBuilder();
        $container->set('request_stack', new RequestStack());
        $container->set('contao.intl.locales', $locales);

        System::setContainer($container);

        $widget = new class extends MetaWizard {
            public function __construct()
            {
            }
        };

        $widget->strTable = 'custom_files';
        $widget->metaFields = ['license' => ['rgxp' => '/^custom:/', 'rgxpErrMsg' => 'Expected a custom license.']];
        $widget->validator(['en' => ['license' => 'custom:value']]);

        $this->assertSame([], $widget->getErrors());

        $widget->validator(['en' => ['license' => 'https://example.org']]);
        $this->assertSame(['Expected a custom license.'], $widget->getErrors());
    }

    public function testValidatesSubmittedMetadataAsAnUpdate(): void
    {
        $validator = $this->createMock(MetadataValidatorInterface::class);
        $validator
            ->expects($this->once())
            ->method('validate')
            ->willReturnCallback(
                function (MetadataUpdate $update): ConstraintViolationList {
                    $this->assertSame('files/photo.jpg', $update->path);
                    $this->assertSame(['en' => ['title' => 'Old']], $update->current->getLocalizedValues());
                    $this->assertSame(['en' => ['title' => 'New']], $update->proposed->getLocalizedValues());

                    return new ConstraintViolationList();
                },
            )
        ;

        $extension = $this->createStub(MetadataValidatorInterface::class);
        $extension
            ->method('validate')
            ->willReturn(new ConstraintViolationList([new ConstraintViolation('Credit required', null, [], null, '', null)]))
        ;

        $composite = new CompositeMetadataValidator([
            'files' => [
                'default' => static fn () => $validator,
                'extension' => static fn () => $extension,
            ],
        ]);

        $this->setUpValidator($composite);

        $widget = new class extends MetaWizard {
            public function __construct()
            {
                $this->objDca = (object) ['activeRecord' => (object) ['path' => 'files/photo.jpg']];
                $this->varValue = ['en' => ['title' => 'Old']];
            }
        };

        $widget->strTable = 'tl_files';
        $widget->metaFields = ['title' => 'maxlength="255"'];
        $widget->validator(['language' => '', 'en' => ['title' => ' New '], 'de' => ['title' => '  ']]);

        $this->assertSame(['Credit required'], $widget->getErrors());
    }

    public function testRejectsNonStringFieldsBeforeNormalization(): void
    {
        $this->setUpValidator(new CompositeMetadataValidator([]));

        $widget = new class extends MetaWizard {
            public function __construct()
            {
            }
        };

        $widget->strTable = 'tl_files';
        $widget->metaFields = ['caption' => ['basicEntities' => true]];

        $previous = $GLOBALS['TL_LANG'] ?? null;
        $GLOBALS['TL_LANG']['ERR']['invalid'] = 'Invalid value';

        try {
            $this->assertSame([], $widget->validator(['en' => ['caption' => []]]));
            $this->assertSame(['Invalid value'], $widget->getErrors());
        } finally {
            if (null === $previous) {
                unset($GLOBALS['TL_LANG']);
            } else {
                $GLOBALS['TL_LANG'] = $previous;
            }
        }
    }

    public function testReportsAllFieldErrorsAndKeepsTheSubmittedValues(): void
    {
        $locales = $this->createStub(Locales::class);
        $locales
            ->method('getDisplayNames')
            ->willReturn(['en' => 'English', 'de' => 'German'])
        ;

        $translator = $this->createStub(TranslatorInterface::class);
        $translator
            ->method('trans')
            ->willReturnCallback(static fn (string $id, array $parameters) => match ($id) {
                'MSC.aw_title' => 'Title',
                'MSC.aw_license' => 'License',
                'tl_files.licenseRgxpError' => '%s (%s) must be a URL.',
                'ERR.maxlength' => vsprintf('%s exceeds %d characters.', $parameters),
                default => $id,
            })
        ;

        $GLOBALS['TL_DCA']['tl_files']['fields']['meta']['eval']['metaFields'] = ['title' => 'maxlength="3"'];
        $framework = $this->createContaoFrameworkStub([Controller::class => $this->createAdapterStub(['loadDataContainer'])]);
        $validator = FilesMetadataValidator::createWithDefaults(Validation::createValidator(), $translator, $locales, $framework);

        $this->setUpValidator($validator);

        $widget = new class extends MetaWizard {
            public function __construct()
            {
            }
        };

        $widget->strTable = 'tl_files';
        $widget->metaFields = ['title' => 'maxlength="255"', 'license' => ['attributes' => 'maxlength="255"', 'dcaPicker' => true]];

        $input = [
            'language' => 'fr',
            'en' => ['title' => 'abcd', 'license' => 'javascript:alert(1)'],
            'de' => ['title' => 'äää', 'license' => 'invalid'],
        ];

        $this->expectUserDeprecationMessage('Since contao/core-bundle 6.1: Deriving file metadata constraints from "tl_files" metaFields is deprecated. Register Symfony constraints with "contao.filesystem.files_metadata_validator" instead.');

        $this->assertSame(['de' => $input['de'], 'en' => $input['en']], $widget->validator($input));
        $this->assertSame(['License (German) must be a URL.', 'Title (English) exceeds 3 characters.', 'License (English) must be a URL.'], $widget->getErrors());
    }

    public function testDeprecatesExternalUseOfTheWidgetValidator(): void
    {
        $validator = new MetaWizardValidator(new CompositeMetadataValidator([]));

        $this->expectUserDeprecationMessage('Since contao/core-bundle 6.1: Calling the internal MetaWizard validator from outside Contao is deprecated.');

        // Call from outside the Contao namespace
        $validate = \Closure::bind(static fn () => $validator->validate('files/photo.jpg', [], []), null, null);
        $validate();
    }

    private function setUpValidator(MetadataValidatorInterface $validator): void
    {
        $container = new ContainerBuilder();
        $container->set('request_stack', new RequestStack());
        $container->set('contao.filesystem.meta_wizard_validator', new MetaWizardValidator($validator));

        System::setContainer($container);
    }
}
