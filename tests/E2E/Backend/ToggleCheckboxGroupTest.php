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

class ToggleCheckboxGroupTest extends AbstractContaoMonorepoE2ETestCase
{
    use BackendTestTrait;

    public function testRemembersTheStateOfACheckboxGroup(): void
    {
        $backend = $this->login();
        $page = $backend->page();

        $url = self::managedEdition()->database()->fixtures()->interpolate('/contao?do=group&act=edit&id={editors}');

        $selector = '#ctrl_modules a[aria-controls="cbc_modules_accounts"][aria-expanded]';

        $toggle = $page->locator($selector);
        $group = $page->locator('#cbc_modules_accounts');

        $backend->visit($url);
        $backend->waitFor($selector);

        $this->assertTrue($group->isHidden());
        $this->assertNotEmpty($toggle->getAttribute('aria-label'));

        foreach ([true, false] as $open) {
            $page->evaluate(
                <<<'JS'
                    () => {
                        const original = window.fetch;

                        window.fetch = async (...args) => {
                            const response = await original(...args);
                            window.toggleRequestStatus = response.status;

                            return response;
                        };
                    }
                    JS,
            );

            $toggle->click();
            $page->waitForFunction('() => window.toggleRequestStatus !== undefined');

            $this->assertLessThan(400, $page->evaluate('() => window.toggleRequestStatus'));
            $this->assertSame($open, $group->isVisible());
            $this->assertSame($open ? 'true' : 'false', $toggle->getAttribute('aria-expanded'));

            $backend->visit($url);
            $backend->waitFor($selector);

            $this->assertSame($open, $group->isVisible());
            $this->assertSame($open ? 'true' : 'false', $toggle->getAttribute('aria-expanded'));
        }
    }

    public function testTogglesARenamedCheckboxGroup(): void
    {
        $backend = $this->login();
        $page = $backend->page();

        $backend->visit(self::managedEdition()->database()->fixtures()->interpolate('/contao?do=group&act=edit&id={editors}'));
        $backend->waitFor('#ctrl_modules a[aria-controls="cbc_modules_accounts"][aria-expanded]');

        $page->locator('#cbc_modules_accounts')->evaluate('group => { group.id = "cbc_renamed"; }');
        $page->locator('#ctrl_modules a[aria-controls="cbc_modules_accounts"]')->click();

        $this->assertTrue($page->locator('#cbc_renamed')->isVisible());
        $this->assertSame('true', $page->locator('#ctrl_modules a[aria-controls="cbc_renamed"]')->getAttribute('aria-expanded'));
    }
}
