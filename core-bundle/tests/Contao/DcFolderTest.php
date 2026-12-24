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
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Tests\TestCase;
use Contao\Database;
use Contao\DC_Folder;
use Contao\DcaLoader;
use Contao\Image\ImportantPart;
use Contao\Input;
use Contao\System;
use Symfony\Component\HttpFoundation\Request;

class DcFolderTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['TL_DCA'], $GLOBALS['TL_MIME'], $GLOBALS['TL_TEST']);
        $this->resetStaticProperties([Config::class, Database::class, DcaLoader::class, Input::class, System::class]);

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
}
