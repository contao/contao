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
use Playwright\Page\PageInterface;

class ToggleFieldTest extends AbstractContaoMonorepoE2ETestCase
{
    use BackendTestTrait;

    public function testTogglesTheVisibilityOfARecord(): void
    {
        $backend = $this->login();
        $page = $backend->page();

        $id = self::managedEdition()->database()->fixtures()->value('article_main_home');
        $record = '[data-contao--operations-menu-record-id-value="'.$id.'"]';

        $backend->visit('/contao?do=article&ptg=all&state=1');
        $this->assertIcons($page, $record, 'visible', 'articles');

        foreach ([['invisible', 'articles_1'], ['visible', 'articles']] as [$icon, $rowIcon]) {
            $page->evaluate(
                <<<'JS'
                    () => {
                        const original = window.fetch;

                        window.fetch = async (...args) => {
                            const response = await original(...args);
                            window.toggleRequestDone = true;

                            return response;
                        };
                    }
                    JS,
            );

            $page->locator($record.' [data-controller~="contao--toggle-field"]:visible')->click();
            $page->waitForFunction('() => window.toggleRequestDone === true');

            $this->assertIcons($page, $record, $icon, $rowIcon);

            $backend->visit('/contao?do=article&ptg=all&state=1');
            $this->assertIcons($page, $record, $icon, $rowIcon);
        }
    }

    public function testKeepsTheIconsIfTheRequestFails(): void
    {
        $backend = $this->login(path: '/contao?do=article&ptg=all&state=1');
        $page = $backend->page();

        $id = self::managedEdition()->database()->fixtures()->value('article_main_home');
        $record = '[data-contao--operations-menu-record-id-value="'.$id.'"]';

        $page->evaluate(
            <<<'JS'
                () => {
                    window.fetch = () => new Promise((resolve) => {
                        window.failToggleRequest = () => resolve(new Response('', { status: 500 }));
                    });
                }
                JS,
        );

        $toggle = $page->locator($record.' [data-controller~="contao--toggle-field"]:visible');
        $toggle->click();

        $this->assertSame('true', $toggle->getAttribute('aria-busy'));
        $this->assertIcons($page, $record, 'visible', 'articles');

        $page->evaluate('() => window.failToggleRequest()');
        $page->waitForFunction('() => document.querySelector(\'[data-controller~="contao--toggle-field"][aria-busy="true"]\') === null');

        $this->assertIcons($page, $record, 'visible', 'articles');
    }

    public function testShowsTheSavedStateAfterGoingBack(): void
    {
        $backend = $this->login(path: '/contao?do=article&ptg=all&state=1');
        $page = $backend->page();

        $id = self::managedEdition()->database()->fixtures()->value('article_main_home');
        $record = '[data-contao--operations-menu-record-id-value="'.$id.'"]';
        $toggle = $page->locator($record.' [data-controller~="contao--toggle-field"]:visible');

        $page->evaluate(
            <<<'JS'
                () => {
                    const original = window.fetch;

                    window.fetch = async (...args) => {
                        window.fetch = original;
                        await new Promise((resolve) => { window.continueRequest = resolve; });

                        const response = await original(...args);
                        window.heldRequestDone = true;

                        return response;
                    };
                }
                JS,
        );

        $toggle->click();
        $page->waitForFunction('() => window.continueRequest !== undefined');

        $backend->clickLink('Pages');

        $page->evaluate('() => window.continueRequest()');
        $page->waitForFunction('() => window.heldRequestDone === true');

        $backend->waitForTurboNavigation(
            static function () use ($backend): void {
                $backend->page()->goBack();
            },
        );

        $this->assertIcons($page, $record, 'invisible', 'articles_1');

        $toggle->click();
        $page->locator($record.' [data-controller~="contao--toggle-field"] img[src*="/visible."]:visible')->waitFor();
    }

    private function assertIcons(PageInterface $page, string $record, string $icon, string $rowIcon): void
    {
        $this->assertSame(1, $page->locator(\sprintf('%s [data-controller~="contao--toggle-field"] img[src*="/%s."]:visible', $record, $icon))->count());
        $this->assertSame(1, $page->locator(\sprintf('%s .tl_left img[src*="/%s."]:visible', $record, $rowIcon))->count());
    }
}
