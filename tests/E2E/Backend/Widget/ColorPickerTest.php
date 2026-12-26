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
use Playwright\Page\PageInterface;

class ColorPickerTest extends AbstractContaoMonorepoE2ETestCase
{
    use BackendTestTrait;

    public function testSavesTheSelectedColor(): void
    {
        $backend = $this->openContentElement();

        $page = $backend->page();
        $page->locator('.widget:has(#ctrl_color_picker) .pcr-button')->click();
        $page->locator('.pcr-app.visible .pcr-swatches button')->first()->click();
        $page->locator('.pcr-app.visible .pcr-save')->click();

        $this->assertSame('a0aec0', $page->locator('#ctrl_color_picker')->inputValue());
    }

    public function testWorksAfterReconnecting(): void
    {
        $page = $this->openContentElement()->page();
        $page->locator('#ctrl_color_picker')->fill('ffffff');

        $this->reconnect($page);

        $page->locator('.widget:has(#ctrl_color_picker) .pcr-button')->click();
        $this->assertSame('#FFFFFF', $page->locator('.pcr-app.visible .pcr-result')->inputValue());

        $page->locator('.pcr-app.visible .pcr-clear')->click();
        $this->assertSame('', $page->locator('#ctrl_color_picker')->inputValue());
    }

    private function openContentElement(): BackendBrowser
    {
        $path = self::managedEdition()->database()->fixtures()->interpolate('/contao?do=article&table=tl_content&id={content_list}&act=edit');

        return $this->login(path: $path);
    }

    private function reconnect(PageInterface $page): void
    {
        $page->evaluate(
            <<<'JS'
                async () => {
                    const widget = document.querySelector('.widget:has(#ctrl_color_picker)');
                    const controller = widget.dataset.controller;

                    widget.dataset.controller = '';
                    await new Promise((resolve) => { setTimeout(resolve); });
                    widget.dataset.controller = controller;
                }
                JS,
        );
    }
}
