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
use Contao\CoreBundle\Tests\TestCase;
use Contao\DcaLoader;
use Contao\FilesModel;
use Contao\System;

class FilesModelTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['TL_DCA'], $GLOBALS['TL_MIME']);
        $this->resetStaticProperties([System::class, Config::class, DcaLoader::class]);

        parent::tearDown();
    }

    public function testGetMetaFieldsSupportsBothConfigurationFormats(): void
    {
        System::setContainer($this->getContainerWithContaoConfiguration($this->getTempDir()));

        $GLOBALS['TL_DCA']['tl_files']['fields']['meta']['eval']['metaFields'] = ['title' => [], 'credit' => []];
        $this->assertSame(['title', 'credit'], FilesModel::getMetaFields());

        $GLOBALS['TL_DCA']['tl_files']['fields']['meta']['eval']['metaFields'] = ['title', 'credit'];
        $this->assertSame(['title', 'credit'], FilesModel::getMetaFields());
    }
}
