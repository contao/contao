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
use Contao\CoreBundle\Intl\Locales;
use Contao\CoreBundle\Tests\TestCase;
use Contao\DC_Folder;
use Contao\MetaWizard;
use Contao\System;

class MetaWizardTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['TL_LANG'], $GLOBALS['TL_MIME'], $GLOBALS['TL_TEST']);
        $this->resetStaticProperties([Config::class, System::class]);

        parent::tearDown();
    }

    public function testStandaloneWidgetsKeepTheirOwnPatterns(): void
    {
        $locales = $this->createStub(Locales::class);
        $locales
            ->method('getDisplayNames')
            ->willReturn(['en' => 'English'])
        ;

        $container = $this->getContainerWithFixtures();
        $container->set('contao.intl.locales', $locales);

        System::setContainer($container);

        $widget = new MetaWizard([
            'strTable' => 'custom_files',
            'metaFields' => ['license' => ['rgxp' => '/^custom:/', 'rgxpErrMsg' => 'Expected a custom license.']],
        ]);

        $GLOBALS['TL_LANG']['MSC']['aw_license'] = 'License';

        $widget->validator(['en' => ['license' => 'custom:value']]);
        $this->assertSame([], $widget->getErrors());

        $widget->validator(['en' => ['license' => 'https://example.org']]);
        $this->assertSame(['Expected a custom license.'], $widget->getErrors());
    }

    public function testRejectsMalformedFileMetadataBeforeNormalization(): void
    {
        System::setContainer($this->getContainerWithFixtures());

        $widget = new MetaWizard([
            'strTable' => 'tl_files',
            'strField' => 'meta',
            'dataContainer' => new \ReflectionClass(DC_Folder::class)->newInstanceWithoutConstructor(),
            'metaFields' => ['caption' => ['basicEntities' => true], 'link' => '', 'title' => ''],
        ]);

        $GLOBALS['TL_LANG']['ERR']['invalid'] = 'Invalid value';

        $input = ['language' => [], 'fr' => 'invalid', 'en' => ['caption' => [], 'link' => ['invalid'], 'title' => ' Title ']];

        $this->assertSame(['en' => ['title' => 'Title']], $widget->validator($input));
        $this->assertSame(array_fill(0, 4, 'Invalid value'), $widget->getErrors());
    }
}
