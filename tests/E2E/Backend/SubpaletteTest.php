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

use Contao\E2eTesting\Browser\BackendBrowser;
use Contao\E2eTests\AbstractContaoMonorepoE2ETestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class SubpaletteTest extends AbstractContaoMonorepoE2ETestCase
{
    use BackendTestTrait;

    public function testTogglesSubpalette(): void
    {
        $backend = $this->login();
        $page = $backend->page();
        $checkbox = $page->locator('input[name="protected"][type="checkbox"]');
        $subpalette = $page->locator('#sub_protected');

        $this->visitPage($backend);

        $this->assertFalse($checkbox->isChecked());
        $this->assertSame(0, $subpalette->count());

        $backend->checkAndWaitForAjax('protected');
        $backend->waitFor('#sub_protected #ctrl_groups');

        $this->visitPage($backend);

        $this->assertTrue($checkbox->isChecked());
        $this->assertTrue($subpalette->isVisible());

        $this->runAndWaitForFetch($backend, static fn () => $checkbox->uncheck());
        $this->assertTrue($subpalette->isHidden());

        $this->runAndWaitForFetch($backend, static fn () => $checkbox->check());
        $this->assertTrue($subpalette->isVisible());
        $this->assertSame(1, $subpalette->count());

        $this->runAndWaitForFetch($backend, static fn () => $checkbox->uncheck());

        $this->visitPage($backend);

        $this->assertFalse($checkbox->isChecked());
        $this->assertSame(0, $subpalette->count());
    }

    #[DataProvider('provideSubmitActions')]
    public function testSubmitsTheFormOnceTheSubpaletteHasLoaded(string $action, string $expected): void
    {
        $backend = $this->login();
        $page = $backend->page();

        $this->visitPage($backend);

        $this->recordSubmit($backend);
        $this->holdNextRequest($backend);

        $page->locator('input[name="protected"][type="checkbox"]')->check();
        $page->waitForFunction('() => window.continueRequest !== undefined');
        $page->evaluate($action);

        $this->assertTrue($page->evaluate('() => window.submittedForm === undefined'));

        $page->evaluate('() => window.continueRequest()');
        $page->waitForFunction('() => window.submittedForm !== undefined');

        $this->assertSame($expected, $page->evaluate('() => window.submittedForm.type'));
        $this->assertTrue($page->evaluate('() => window.submittedForm.hasSubpalette'));

        $this->runAndWaitForFetch($backend, static fn () => $page->locator('input[name="protected"][type="checkbox"]')->uncheck());
    }

    public static function provideSubmitActions(): iterable
    {
        yield 'save button' => ['() => document.querySelector(\'button[name="save"]\').click()', 'save'];
        yield 'auto submit' => ['() => document.querySelector(\'select[name="type"]\').dispatchEvent(new Event("change", { bubbles: true }))', 'auto'];
        yield 'save button after auto submit' => ['() => { document.querySelector(\'select[name="type"]\').dispatchEvent(new Event("change", { bubbles: true })); document.querySelector(\'button[name="save"]\').click(); }', 'save'];
    }

    #[DataProvider('provideSubmitActions')]
    public function testDoesNotSubmitTheFormIfTheSubpaletteCannotBeLoaded(string $action, string $type): void
    {
        $backend = $this->login();
        $page = $backend->page();
        $checkbox = $page->locator('input[name="protected"][type="checkbox"]');

        $this->visitPage($backend);
        $this->recordSubmit($backend);
        $this->holdNextRequest($backend);

        $checkbox->check();

        $page->waitForFunction('() => window.continueRequest !== undefined');
        $page->evaluate($action);
        $page->evaluate('() => window.continueRequest(true)');
        $page->locator('input[name="protected"][type="checkbox"][aria-busy="false"]')->waitFor();

        $this->assertFalse($checkbox->isChecked());
        $this->assertTrue($page->evaluate('() => window.submittedForm === undefined'), \sprintf('The "%s" submit must be dropped.', $type));
        $this->assertSame(0, $page->locator('input[name="SUBMIT_TYPE"]')->count());
        $this->assertFalse($checkbox->evaluate('el => el.form.noValidate'));
    }

    public function testShowsTheSavedStateAfterGoingBack(): void
    {
        $backend = $this->login();
        $page = $backend->page();
        $checkbox = $page->locator('input[name="protected"][type="checkbox"]');

        $this->visitPage($backend);

        $backend->clickLink('Articles');
        $backend->waitForTurboNavigation(
            static function () use ($backend): void {
                $backend->page()->goBack();
            },
        );

        $this->holdNextRequest($backend);

        $checkbox->check();
        $page->waitForFunction('() => window.continueRequest !== undefined');

        $backend->clickLink('Articles');

        $page->evaluate('() => window.continueRequest()');
        $page->waitForFunction('() => window.heldRequestDone === true');

        $backend->waitForTurboNavigation(
            static function () use ($backend): void {
                $backend->page()->goBack();
            },
        );

        $this->assertTrue($checkbox->isChecked());
        $this->assertSame(1, $page->locator('#sub_protected')->count());
        $this->assertNotSame('true', $checkbox->getAttribute('aria-busy'));

        $this->runAndWaitForFetch($backend, static fn () => $checkbox->uncheck());
    }

    private function visitPage(BackendBrowser $backend): void
    {
        $fixtures = self::managedEdition()->database()->fixtures();
        $backend->visit($fixtures->interpolate('/contao?do=page&act=edit&id={page_main_home}'));

        $legend = $backend->page()->locator('fieldset.collapsed:has(input[name="protected"]) legend button');

        if ($legend->count()) {
            $legend->click();
        }
    }

    private function recordSubmit(BackendBrowser $backend): void
    {
        $backend->page()->evaluate(
            <<<'JS'
                () => document.addEventListener('submit', (event) => {
                    if (event.defaultPrevented) {
                        return;
                    }

                    event.preventDefault();

                    window.submittedForm = {
                        type: new FormData(event.target, event.submitter).get('SUBMIT_TYPE') ?? event.submitter?.name,
                        hasSubpalette: document.getElementById('sub_protected') !== null,
                    };
                })
                JS,
        );
    }

    private function holdNextRequest(BackendBrowser $backend): void
    {
        $backend->page()->evaluate(
            <<<'JS'
                () => {
                    const original = window.fetch;

                    window.fetch = async (...args) => {
                        if (args[1]?.method !== 'POST') {
                            return original(...args);
                        }

                        window.fetch = original;
                        const fail = await new Promise((resolve) => { window.continueRequest = resolve; });
                        const response = fail ? new Response('', { status: 500 }) : await original(...args);
                        window.heldRequestDone = true;

                        return response;
                    };
                }
                JS,
        );
    }

    /**
     * @param callable(): mixed $action
     */
    private function runAndWaitForFetch(BackendBrowser $backend, callable $action): void
    {
        $backend->page()->evaluate(
            <<<'JS'
                (() => {
                    const original = window.fetch;

                    window.fetch = async (...args) => {
                        try {
                            return await original(...args);
                        } finally {
                            window.fetch = original;
                            window.subpaletteRequestDone = true;
                        }
                    };

                    window.subpaletteRequestDone = false;

                    return null;
                })()
                JS,
        );

        $action();

        $backend->page()->waitForFunction('() => window.subpaletteRequestDone === true');
    }
}
