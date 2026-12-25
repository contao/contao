<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\E2eTests\Backend\Widget;

use Contao\E2eTesting\Browser\BackendBrowser;
use Contao\E2eTests\AbstractContaoMonorepoE2ETestCase;
use Contao\E2eTests\Backend\BackendTestTrait;

class PickerTest extends AbstractContaoMonorepoE2ETestCase
{
    use BackendTestTrait;

    public function testReloadsTheWidgetWithTheSelectedRecords(): void
    {
        $fixtures = self::managedEdition()->database()->fixtures();
        $main = $fixtures->value('page_main_website');
        $microsite = $fixtures->value('page_microsite');
        $form = $fixtures->value('form_contact');

        $backend = $this->openContentElement();

        $this->pick($backend, '#pt_picker_pages', [$main, $microsite], 'Picker "pages" & more');
        $this->assertPicked($backend, 'picker_pages', $main.','.$microsite);
        $this->assertSame('pt_picker_pages', $backend->page()->evaluate('() => document.activeElement.id'));

        $this->pick($backend, '#pt_picker_pages', [$main]);
        $this->assertPicked($backend, 'picker_pages', (string) $microsite);

        $this->pick($backend, '#picker_picker_form', [$form]);
        $this->assertPicked($backend, 'picker_form', (string) $form);

        $backend->submitForm('Save');

        $this->assertPicked($backend, 'picker_pages', (string) $microsite);
        $this->assertPicked($backend, 'picker_form', (string) $form);
    }

    public function testDoesNotKeepTheLoadingStateAfterGoingBack(): void
    {
        $backend = $this->openContentElement();
        $backend->page()->evaluate(
            <<<'JS'
                () => {
                    const original = window.fetch;

                    window.fetch = () => {
                        window.fetch = original;
                        window.requestStarted = true;

                        return new Promise(() => {});
                    };
                }
                JS,
        );

        $this->pick($backend, '#pt_picker_pages', [self::managedEdition()->database()->fixtures()->value('page_microsite')]);

        $backend->page()->waitForFunction('() => window.requestStarted === true');

        $backend->clickLink('Pages');
        $backend->waitForTurboNavigation(
            static function () use ($backend): void {
                $backend->page()->goBack();
            },
        );

        $this->assertNotSame('true', $backend->page()->locator('#pt_picker_pages')->getAttribute('aria-busy'));
    }

    public function testSubmitsTheFormAfterSelectingAFile(): void
    {
        $uuid = (string) $this->registerDummyImage('files/media/dummy.jpg');

        $backend = $this->openContentElement();
        $backend->page()->evaluate('() => { document.querySelector("#tl_content").dataset.outdated = ""; }');

        $this->pick($backend, '#ft_picker_file', ['files/media']);

        $backend->waitFor('#tl_content:not([data-outdated])');

        $value = $backend->page()->locator('#ctrl_picker_file')->inputValue();

        $this->assertNotSame('', $value);
        $this->assertNotSame($uuid, $value);
        $this->assertPicked($backend, 'picker_file', $value);
    }

    public function testReloadsTheWidgetInsideARowWizard(): void
    {
        $page = self::managedEdition()->database()->fixtures()->value('page_microsite');

        $backend = $this->openContentElement();

        $this->pick($backend, '#ctrl_picker_row_wizard > tbody > tr:nth-child(2) [data-contao--modal-selector-target="button"]', [$page]);

        $widget = '#ctrl_picker_row_wizard > tbody > tr:nth-child(%d) input[name="picker_row_wizard[%d][page]"]';

        $backend->waitFor(\sprintf($widget, 2, 1).'[value="'.$page.'"]');
        $this->assertSame('', $backend->page()->locator(\sprintf($widget, 1, 0))->inputValue());
    }

    public function testReloadsTheWidgetInACopiedAndMovedRow(): void
    {
        $value = self::managedEdition()->database()->fixtures()->value('page_microsite');

        $backend = $this->openContentElement();

        $page = $backend->page();
        $page->evaluate(
            <<<'JS'
                () => {
                    const original = window.fetch;

                    window.fetch = async (...args) => {
                        window.fetch = original;
                        await new Promise((resolve) => { window.continueRequest = resolve; });

                        return original(...args);
                    };
                }
                JS,
        );

        $row = '#ctrl_picker_row_wizard > tbody > tr:nth-child(%d) ';
        $button = $row.'[data-contao--modal-selector-target="button"]';
        $input = $row.'input[data-contao--modal-selector-target="input"]';
        $copy = $row.'[data-contao--row-wizard-target="copy"]';

        $this->pick($backend, \sprintf($button, 2), [$value]);

        $page->waitForFunction('() => window.continueRequest !== undefined');
        $page->locator(\sprintf($copy, 2))->click();
        $page->locator(\sprintf($button, 3))->waitFor();

        $this->assertNotSame('true', $page->locator(\sprintf($button, 3))->getAttribute('aria-busy'));

        $page->locator(\sprintf($copy, 1))->click();
        $page->locator(\sprintf($button, 4))->waitFor();
        $page->evaluate('() => window.continueRequest()');

        $backend->waitFor(\sprintf($input, 3).'[value="'.$value.'"]');
        $this->assertSame('picker_row_wizard[2][page]', $page->locator(\sprintf($input, 3))->getAttribute('name'));
    }

    private function openContentElement(): BackendBrowser
    {
        return $this->login(path: self::managedEdition()->database()->fixtures()->interpolate('/contao?do=article&table=tl_content&act=edit&id={content_list}'));
    }

    /**
     * @param list<int|string> $values
     */
    private function pick(BackendBrowser $backend, string $button, array $values, string|null $title = null): void
    {
        $backend->page()->locator($button)->click();

        if (null !== $title) {
            $this->assertSame($title, $backend->page()->locator('.modal-header h1')->innerText());
        }

        $frame = $backend->page()->frameLocator('.modal iframe');

        foreach ($values as $value) {
            $frame->locator(\sprintf('#tl_listing input[value="%s"]', $value))->click();
        }

        $backend->page()->locator('.modal-footer .primary:enabled')->click();
    }

    private function assertPicked(BackendBrowser $backend, string $field, string $value): void
    {
        $input = \sprintf('#ctrl_%s[value="%s"]', $field, $value);
        $backend->waitFor($input);

        $this->assertSame(\count(explode(',', $value)), $backend->page()->locator(\sprintf('#sort_%s > li', $field))->count());
        $this->assertSame(1, $backend->page()->locator(\sprintf('[data-controller~="contao--modal-selector"]:has(%s)', $input))->count());
    }
}
