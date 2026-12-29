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

use Contao\Config;
use Contao\Controller;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsManager;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataChangeSet;
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Filesystem\FilesMetadataValidator;
use Contao\CoreBundle\Filesystem\InvalidMetadataException;
use Contao\CoreBundle\Filesystem\Reference\PathReference;
use Contao\CoreBundle\Intl\Locales;
use Contao\CoreBundle\String\HtmlAttributes;
use Contao\CoreBundle\Tests\TestCase;
use Contao\Database;
use Contao\Database\Result;
use Contao\DC_Folder;
use Contao\DcaLoader;
use Contao\Image;
use Contao\Image\ImportantPart;
use Contao\Input;
use Contao\MetaWizard;
use Contao\System;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\Validation;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\Runtime\EscaperRuntime;
use Twig\TwigFunction;

class DcFolderTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['BE_FFL'], $GLOBALS['TL_LANG'], $GLOBALS['TL_DCA'], $GLOBALS['TL_MIME'], $GLOBALS['TL_TEST']);
        $this->resetStaticProperties([Config::class, ConstraintValidator::class, Database::class, DcaLoader::class, Image::class, Input::class, System::class]);

        parent::tearDown();
    }

    public function testSavingTranslationsOnlyReplacesFieldsInTheWidget(): void
    {
        $path = 'files/photo.jpg';
        $translations = ['de' => ['title' => 'München']];

        $metadata = new ExtraMetadata(['importantPart' => new ImportantPart(0.1, 0.2, 0.3, 0.4)]);
        $metadata = $metadata->withLocalized('credit', 'en', 'Alice');

        $manager = $this->createMock(DbafsManager::class);
        $manager
            ->method('getExtraMetadata')
            ->willReturn($metadata->withLocalized('title', 'en', 'Munich')->withLocalized('alt', 'de', 'Skyline'))
        ;
        $manager
            ->expects($this->once())
            ->method('setExtraMetadata')
            ->with($path, $metadata->withLocalized('title', 'de', 'München'))
        ;

        $container = $this->getContainerWithFixtures();
        $container->set('contao.filesystem.dbafs_manager', $manager);
        $container->set('contao.routing.scope_matcher', $this->mockScopeMatcher());
        $container->get('request_stack')->push(Request::create('/contao', 'POST', ['FORM_SUBMIT' => 'tl_files']));

        System::setContainer($container);
        Controller::loadDataContainer('tl_files');

        $GLOBALS['TL_DCA']['tl_files']['fields']['meta']['eval']['metaFields'] = ['title' => '', 'alt' => ''];

        $dc = new \ReflectionClass(DC_Folder::class)->newInstanceWithoutConstructor();
        new \ReflectionProperty($dc, 'strTable')->setValue($dc, 'tl_files');
        new \ReflectionProperty($dc, 'strField')->setValue($dc, 'meta');
        new \ReflectionProperty($dc, 'blnIsDbAssisted')->setValue($dc, true);
        new \ReflectionProperty($dc, 'objActiveRecord')->setValue($dc, (object) ['path' => $path]);

        new \ReflectionMethod($dc, 'save')->invoke($dc, serialize($translations));
    }

    public function testReportsMetadataViolationsFromTheSaveWithoutRevalidatingExistingValues(): void
    {
        $current = new ExtraMetadata()->withLocalized('license', 'en', 'invalid');
        $input = ['en' => ['license' => 'invalid'], 'de' => ['license' => ' invalid ', 'title' => 'Title']];

        $manager = $this->createMock(DbafsManager::class);
        $manager
            ->method('getExtraMetadata')
            ->willReturn($current)
        ;
        $manager
            ->expects($this->once())
            ->method('setExtraMetadata')
            ->willReturnCallback(
                static function (string $path, ExtraMetadata $metadata) use ($current): void {
                    $validator = FilesMetadataValidator::createWithDefaults(Validation::createValidator());

                    $violations = $validator->validate(new PathReference('files', 'photo.jpg'), new MetadataChangeSet($current, $metadata));
                    $violations->add(new ConstraintViolation('Missing credit.', null, [], null, '', null));

                    $violations->add(new ConstraintViolation('Unmapped error.', null, [], null, '[title][en]..', null));

                    throw new InvalidMetadataException($metadata, $violations);
                },
            )
        ;

        $container = $this->getContainerWithFixtures();
        $container->set('contao.filesystem.dbafs_manager', $manager);
        $container->set('contao.routing.scope_matcher', $this->mockScopeMatcher());

        $translator = new IdentityTranslator();
        $translator->setLocale('en');

        $container->set('translator', $translator);
        $container->setParameter('contao.backend.icons', ['delete.svg' => ['path' => 'delete.svg', 'width' => 16, 'height' => 16]]);

        $request = Request::create('/contao', 'POST', ['FORM_SUBMIT' => 'tl_files', 'meta' => $input]);
        $request->attributes->set('_scope', 'backend');

        $container->get('request_stack')->push($request);

        $locales = $this->createStub(Locales::class);
        $locales
            ->method('getDisplayNames')
            ->willReturn(['en' => 'English', 'de' => 'German'])
        ;

        $container->set('contao.intl.locales', $locales);

        $loader = new FilesystemLoader();
        $loader->addPath(__DIR__.'/../../contao/templates', 'Contao');

        $twig = new Environment($loader);
        $twig->addExtension(new TranslationExtension($translator));
        $twig->addFunction(new TwigFunction('attrs', static fn (HtmlAttributes|string|null $attributes = null): HtmlAttributes => new HtmlAttributes($attributes), ['is_safe' => ['html']]));
        $twig->addFunction(new TwigFunction('backend_icon', static fn (): string => ''));
        $twig->getRuntime(EscaperRuntime::class)->addSafeClass(HtmlAttributes::class, ['html']);

        $container->set('twig', $twig);

        System::setContainer($container);
        Controller::loadDataContainer('tl_files');

        $languages = $this->createStub(Result::class);
        $languages
            ->method('fetchEach')
            ->willReturn([])
        ;

        $database = $this->createStub(Database::class);
        $database
            ->method('query')
            ->willReturn($languages)
        ;
        new \ReflectionProperty(Database::class, 'objInstance')->setValue(null, $database);

        $widget = new class extends MetaWizard {
            public function parse($arrAttributes = null): string
            {
                return $this->generateWithError(true);
            }
        };

        $GLOBALS['BE_FFL']['testMetaWizard'] = $widget::class;

        $GLOBALS['TL_DCA']['tl_files']['fields']['meta'] = [
            'inputType' => 'testMetaWizard',
            'exclude' => false,
            'eval' => [
                'metaFields' => [
                    'title' => 'maxlength="255"',
                    'license' => ['rgxp' => '#(^$|^{{link_url::.+$|^https?://.+$)#', 'rgxpErrMsg' => '%s (%s) must be a URL.'],
                ],
            ],
            'save_callback' => [
                static function (string $value): string {
                    $translations = unserialize($value, ['allowed_classes' => false]);
                    $translations['de']['title'] = str_repeat('x', 256);

                    return serialize($translations);
                },
            ],
        ];

        $GLOBALS['TL_LANG']['MSC']['delete'] = 'Delete';
        $GLOBALS['TL_LANG']['MSC']['aw_license'] = 'License';
        $GLOBALS['TL_LANG']['MSC']['aw_title'] = 'Title';
        $GLOBALS['TL_LANG']['ERR']['maxlength'] = '%s exceeds %d characters.';

        $dc = new \ReflectionClass(DC_Folder::class)->newInstanceWithoutConstructor();
        new \ReflectionProperty($dc, 'strTable')->setValue($dc, 'tl_files');
        new \ReflectionProperty($dc, 'strField')->setValue($dc, 'meta');
        new \ReflectionProperty($dc, 'strInputName')->setValue($dc, 'meta');
        new \ReflectionProperty($dc, 'blnIsDbAssisted')->setValue($dc, true);
        new \ReflectionProperty($dc, 'objActiveRecord')->setValue($dc, (object) ['path' => 'files/photo.jpg']);

        $html = new \ReflectionMethod($dc, 'row')->invoke($dc);
        $this->assertTrue(new \ReflectionProperty($dc, 'noReload')->getValue($dc));

        $crawler = new Crawler($html);
        $this->assertSame(['Title', 'License'], $crawler->filterXPath('//li[@data-language="de"]/label[@class="error"]')->extract(['_text']));
        $this->assertCount(0, $crawler->filterXPath('//li[@data-language="en"]/label[@class="error"]'));
        $this->assertSame('invalid', $crawler->filterXPath('//input[@name="meta[de][license]"]')->attr('value'));
        $this->assertSame('Title', $crawler->filterXPath('//input[@name="meta[de][title]"]')->attr('value'));

        $this->assertSame(
            ['License (German) must be a URL.', 'Title (German) exceeds 255 characters.', 'Missing credit.', 'Unmapped error.'],
            $crawler->filterXPath('//p[contains(@class, "tl_error")]')->extract(['_text']),
        );
    }
}
