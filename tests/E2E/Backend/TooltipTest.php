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

class TooltipTest extends AbstractContaoMonorepoE2ETestCase
{
    use BackendTestTrait;

    public function testDoesNotShowTheNativeTooltipAfterAClick(): void
    {
        $backend = $this->login();
        $page = $backend->page();
        $button = $page->locator('#profileButton');
        $tooltip = $page->locator('#tooltip');

        $button->hover();
        $tooltip->waitFor(['state' => 'visible']);

        $this->assertSame('Show user profile', trim((string) $tooltip->textContent()));
        $this->assertNull($button->getAttribute('title'));

        $button->click();
        $button->hover(['position' => ['x' => 5, 'y' => 5]]);

        $this->assertSame('true', $button->getAttribute('aria-expanded'));
        $this->assertNull($button->getAttribute('title'));
        $this->assertSame('Hide user profile', $button->getAttribute('data-original-title'));

        $page->waitForFunction('() => document.getElementById("tooltip").checkVisibility() && document.getElementById("tooltip").textContent.trim() === "Hide user profile"');

        $page->mouse()->move(0, 0);

        $this->assertSame('Hide user profile', $button->getAttribute('title'));
    }

    public function testDoesNotShowTheTooltipAfterAKeyboardClick(): void
    {
        $backend = $this->login();
        $page = $backend->page();

        $button = $page->locator('#profileButton');
        $button->focus();

        $page->keyboard()->press('Enter');

        $this->assertSame('true', $button->getAttribute('aria-expanded'));

        // The title has not been migrated, so the tooltip is not shown
        $this->assertSame('Hide user profile', $button->getAttribute('title'));
        $this->assertNull($button->getAttribute('data-original-title'));
    }

    public function testShowsTheTooltipOfAnOperationWhenHoveringItsIcon(): void
    {
        $backend = $this->login();
        $backend->visit('/contao?do=article&ptg=all&state=1');

        $id = self::managedEdition()->database()->fixtures()->value('article_main_home');
        $record = '[data-contao--operations-menu-record-id-value="'.$id.'"]';

        $backend->clickButton($record.' [data-contao--operations-menu-target="controller"]');
        $backend->waitFor('.operations-menu.show');

        $page = $backend->page();
        $toggle = $page->locator('.operations-menu.show a[data-controller~="contao--toggle-field"]');
        $title = $toggle->getAttribute('title');

        $this->assertNotEmpty($title);

        $toggle->locator('img:visible')->hover();

        $page->waitForFunction('(title) => document.getElementById("tooltip").checkVisibility() && document.getElementById("tooltip").textContent.trim() === title', $title);

        $this->assertNull($toggle->getAttribute('title'));
    }
}
