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
use PHPUnit\Framework\Attributes\DataProvider;

class AutoSubmitTest extends AbstractContaoMonorepoE2ETestCase
{
    use BackendTestTrait;

    /**
     * @param list<string> $clicks
     */
    #[DataProvider('widgetProvider')]
    public function testSubmitsTheFormOnChange(array $clicks, string $saved): void
    {
        $url = self::managedEdition()->database()->fixtures()->interpolate('/contao?do=article&table=tl_content&act=edit&id={content_list}');

        $backend = $this->login();
        $backend->visit($url);

        $page = $backend->page();

        $page->evaluate(
            <<<'JS'
                () => {
                    document.querySelector('#tl_content').dataset.outdated = '';

                    document.addEventListener('submit', ({ target, submitter }) => {
                        window.submitType = new FormData(target, submitter).get('SUBMIT_TYPE');
                    });
                }
                JS,
        );

        foreach ($clicks as $selector) {
            $page->locator($selector)->click();
        }

        $page->waitForFunction('() => document.querySelector("#tl_content:not([data-outdated])") !== null');
        $this->assertSame('auto', $page->evaluate('() => window.submitType'));

        $backend->visit($url);
        $this->assertTrue($page->evaluate($saved));
    }

    public function testDoesNotSubmitTheFormWhenTogglingASubpalette(): void
    {
        $backend = $this->login(path: self::managedEdition()->database()->fixtures()->interpolate('/contao?do=page&act=edit&id={page_main_home}'));

        $page = $backend->page();
        $page->evaluate('() => { document.addEventListener("submit", () => { window.isSubmitted = true; }); }');

        $legend = $page->locator('fieldset.collapsed:has(input[name="protected"]) legend button');

        if ($legend->count()) {
            $legend->click();
        }

        $backend->checkAndWaitForAjax('protected');
        $backend->waitFor('#sub_protected #ctrl_groups');

        $this->assertNull($page->evaluate('() => window.isSubmitted ?? null'));
    }

    public static function widgetProvider(): iterable
    {
        yield 'radio button' => [
            ['input[name="auto_submit_radio"][value="b"]'],
            '() => document.querySelector(\'input[name="auto_submit_radio"][value="b"]\').checked',
        ];

        yield 'select all checkbox' => [
            ['#check_all_auto_submit_checkboxes'],
            '() => document.querySelectorAll(\'input[name="auto_submit_checkboxes[]"]:checked\').length === 2',
        ];

        yield 'date picker' => [
            ['#toggle_auto_submit_date', '.air-datepicker-cell.-day-:not(.-other-month-) >> nth=15'],
            '() => document.querySelector("#ctrl_auto_submit_date").value !== ""',
        ];
    }
}
