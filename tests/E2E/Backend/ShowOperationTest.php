<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\E2eTests\Backend;

use Contao\E2eTests\AbstractContaoMonorepoE2ETestCase;

class ShowOperationTest extends AbstractContaoMonorepoE2ETestCase
{
    use BackendTestTrait;

    public function testShowsRecordDetailsInModal(): void
    {
        $backend = $this->login();
        $backend->visit('/contao?do=article&ptg=all&state=1');

        $id = self::managedEdition()->database()->fixtures()->value('article_main_home');
        $record = '[data-contao--operations-menu-record-id-value="'.$id.'"]';

        $backend->clickButton($record.' [data-contao--operations-menu-target="controller"]');
        $backend->waitFor('.operations-menu.show');
        $backend->page()->locator('.operations-menu.show a.show')->click();

        $frame = $backend->page()->frameLocator('.simple-modal iframe');
        $frame->locator('table.tl_show, .tl_listing_container')->first()->waitFor();

        $this->assertSame(1, $frame->locator('table.tl_show')->count(), $frame->locator('body')->innerText());
        $this->assertStringContainsString('Main website home', $frame->locator('table.tl_show')->innerText());
    }
}
