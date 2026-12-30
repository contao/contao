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
use Contao\E2eTesting\Browser\BrowserOptions;
use Contao\E2eTests\AbstractContaoMonorepoE2ETestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class ModalTest extends AbstractContaoMonorepoE2ETestCase
{
    use BackendTestTrait;

    #[DataProvider('provideCloseActions')]
    public function testClosesTheModalWithoutChangingTheValue(string $selector, string|null $key): void
    {
        $backend = $this->openContentElement();

        $page = $backend->page();
        $page->locator('#pt_picker_pages')->press('Enter');

        $element = $page->locator($selector);

        if (null === $key) {
            $element->click();
        } else {
            $page->frameLocator('.modal iframe')->locator('#tl_listing')->waitFor();
            $element->press($key);
        }

        $page->locator('.modal')->waitFor(['state' => 'detached']);

        $this->assertSame('', $page->locator('#ctrl_picker_pages')->inputValue());
        $this->assertSame('pt_picker_pages', $page->evaluate('() => document.activeElement.id'));
    }

    public static function provideCloseActions(): iterable
    {
        yield 'close button' => ['.modal .close', null];
        yield 'cancel button' => ['.modal .btn:not(.primary)', null];
        yield 'escape' => ['.modal .close', 'Escape'];
    }

    public function testNamesTheModalAndTheIframe(): void
    {
        $page = $this->openContentElement()->page();
        $page->locator('#pt_picker_pages')->click();

        $title = $page->locator('.modal h1')->innerText();

        $this->assertNotEmpty($title);
        $this->assertSame($title, $page->locator('.modal')->getAttribute('aria-label'));
        $this->assertSame($title, $page->locator('.modal iframe')->getAttribute('title'));
    }

    public function testClosesTheModalIfEscapeIsPressedInsideTheIframe(): void
    {
        $backend = $this->openContentElement();

        $page = $backend->page();
        $page->locator('#pt_picker_pages')->click();

        $frame = $page->frameLocator('.modal iframe');
        $frame->locator('#tl_listing input[name="picker[]"]')->first()->press('Escape');

        $page->locator('.modal')->waitFor(['state' => 'detached']);
        $this->assertSame('', $page->locator('#ctrl_picker_pages')->inputValue());
    }

    public function testDispatchesTheLegacyEventsAroundThePickerCallback(): void
    {
        $page = $this->openContentElement()->page();
        $page->evaluate(
            <<<'JS'
                () => {
                    window.modalEvents = [];

                    for (const name of ['show', 'hide']) {
                        document.addEventListener(`contao--simple-modal:${name}`, () => window.modalEvents.push(name));
                    }

                    Backend.openModalSelector({
                        id: 'tl_listing',
                        title: 'Pages',
                        url: document.querySelector('#pt_picker_pages').href,
                        callback: () => window.modalEvents.push('callback'),
                    });
                }
                JS,
        );

        $page->locator('.modal .btn.primary:enabled')->click();
        $page->locator('.modal')->waitFor(['state' => 'detached']);

        $this->assertSame(['show', 'callback', 'hide'], $page->evaluate('() => window.modalEvents'));

        $page->evaluate('() => { window.modalEvents = []; Backend.openModalImage({ title: "Image", url: "/preview.jpg" }); }');
        $page->locator('.modal .close')->click();
        $page->locator('.modal')->waitFor(['state' => 'detached']);

        $this->assertSame([], $page->evaluate('() => window.modalEvents'));
    }

    public function testClosesTheImageModalOnBackdropClick(): void
    {
        $backend = $this->openContentElement();

        $page = $backend->page();
        $page->evaluate('() => { Backend.openModalImage({ title: "<b>Title</b>", url: "/preview.jpg", width: 400 }); }');

        $this->assertSame('<b>Title</b>', $page->locator('.modal h1')->innerText());

        $page->mouse()->click(5, 5);
        $page->locator('.modal')->waitFor(['state' => 'detached']);
    }

    // TODO: use ".modal" in the DatePickerTest once #10773 has been merged
    // $frame = $page->frameLocator('.modal iframe');
    // $this->assertTrue($page->locator('.modal')->evaluate('…'));

    public function testOpensANestedPickerInTheOuterPage(): void
    {
        $fixtures = self::managedEdition()->database()->fixtures();
        $page = $this->login(path: $fixtures->interpolate('/contao?do=article&table=tl_content&id={article_microsite_home}'))->page();

        $edit = $page->locator('.tl_header a.edit:visible')->first();
        $edit->evaluate('(link, href) => link.href = href', $fixtures->interpolate('/contao?do=article&table=tl_content&act=edit&id={content_list}'));
        $edit->click();

        $page->frameLocator('.modal iframe')->locator('#pt_picker_pages')->click();
        $page->locator('.modal')->nth(1)->waitFor();
        $page->waitForFunction('() => 1 === new Set([...document.querySelectorAll(".modal")].map(dialog => { const { left, width } = dialog.getBoundingClientRect(); return `${left}/${width}`; })).size');

        $picker = $page->frameLocator('.modal:last-child iframe')->locator('#tl_listing input[name="picker[]"]')->first();
        $value = $picker->inputValue();

        $picker->check();

        $page->locator('.modal-footer .primary:enabled')->click();
        $page->locator('.modal')->nth(1)->waitFor(['state' => 'detached']);

        $this->assertSame(1, $page->locator('.modal')->count());

        $page->frameLocator('.modal iframe')->locator(\sprintf('#ctrl_picker_pages[value="%s"]', $value))->waitFor(['state' => 'attached']);
    }

    public function testUsesTheFullWidthOnSmallScreens(): void
    {
        $fixtures = self::managedEdition()->database()->fixtures();

        $page = $this->login(
            options: BrowserOptions::create()->withViewport(420, 900),
            path: $fixtures->interpolate('/contao?do=article&table=tl_content&id={article_microsite_home}'),
        )->page();

        $edit = $page->locator('.tl_header a.edit')->first();
        $edit->evaluate('(link, href) => { link.href = href; link.click(); }', $fixtures->interpolate('/contao?do=article&table=tl_content&act=edit&id={content_list}'));

        $page->frameLocator('.modal iframe')->locator('#pt_picker_pages')->click();
        $page->locator('.modal')->nth(1)->waitFor();

        $positions = '(expected) => expected === [...document.querySelectorAll(".modal")].map(dialog => { const { left, width } = dialog.getBoundingClientRect(); return `${left}/${width}`; }).join()';

        $page->waitForFunction($positions, '0/420,0/420');
        $page->locator('.modal')->nth(1)->locator('.close')->click();
        $page->waitForFunction($positions, '0/420');

        $this->assertSame(1, $page->locator('.modal')->count());
    }

    public function testDoesNotCloseOnBackdropClick(): void
    {
        $page = $this->openContentElement()->page();
        $page->locator('#pt_picker_pages')->click();
        $page->frameLocator('.modal iframe')->locator('#tl_listing')->waitFor();
        $page->mouse()->click(5, 300);

        $this->assertTrue($page->locator('.modal')->evaluate('dialog => dialog.open'));
    }

    public function testOpensTheParentRecordInAModal(): void
    {
        $backend = $this->login(path: self::managedEdition()->database()->fixtures()->interpolate('/contao?do=article&table=tl_content&id={article_microsite_home}'));

        $page = $backend->page();
        $page->locator('.tl_header a.edit:visible')->first()->click();
        $page->frameLocator('.modal iframe')->locator('form#tl_article')->waitFor();

        $url = $page->evaluate('() => document.querySelector(".modal iframe").src');

        $this->assertStringContainsString('table=tl_article', $url);
        $this->assertStringContainsString('popup=1&nb=1', $url);
    }

    private function openContentElement(): BackendBrowser
    {
        return $this->login(path: self::managedEdition()->database()->fixtures()->interpolate('/contao?do=article&table=tl_content&act=edit&id={content_list}'));
    }
}
