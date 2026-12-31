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
use Contao\InstallationRecipe\Fixture\FixtureSet;
use PHPUnit\Framework\Attributes\DataProvider;
use Playwright\Locator\LocatorInterface;

class InsertTagSuggestionsTest extends AbstractContaoMonorepoE2ETestCase
{
    use BackendTestTrait;

    private const string FIELD_OPTION = '.insert-tag-suggestions:popover-open [role="option"]';

    private const string EDITOR_OPTION = '.tox-autocompleter .tox-collection__item';

    #[DataProvider('selectionProvider')]
    public function testTextFieldInsertsTheSelectedInsertTag(string|null $key): void
    {
        $backend = $this->openTextElement();
        $page = $backend->page();

        $headline = $page->locator('#ctrl_headline');
        $headline->click();

        $page->keyboard()->type('Read {{link_u');

        $option = $page->locator(self::FIELD_OPTION.'[aria-selected="true"]');
        $option->waitFor();

        $this->assertSame('{{link_url::*}}', $option->locator('.suggestion-snippet')->innerText());

        null === $key ? $option->click() : $page->keyboard()->press($key);
        $this->waitUntilClosed($backend, self::FIELD_OPTION);

        // The caret is where the parameter belongs and the field keeps the focus
        $page->keyboard()->type('1');
        $this->assertSame('Read {{link_url::1}}', $headline->inputValue());

        $backend->submitForm('Save');
        $this->assertSame('Read {{link_url::1}}', $headline->inputValue());
    }

    public static function selectionProvider(): iterable
    {
        yield 'with Enter' => ['Enter'];
        yield 'with Tab' => ['Tab'];
        yield 'with a click' => [null];
    }

    public function testTextFieldListCanBeUsedWithTheKeyboard(): void
    {
        $backend = $this->openTextElement();
        $page = $backend->page();
        $keyboard = $page->keyboard();

        $options = $page->locator(self::FIELD_OPTION);
        $selected = static fn () => $options->evaluateAll('options => options.findIndex(option => option.ariaSelected === "true")');

        $page->locator('#ctrl_headline')->click();
        $keyboard->type('{{link');
        $options->first()->waitFor();
        $this->assertSame('list', $page->locator('#ctrl_headline')->getAttribute('aria-autocomplete'));
        $this->assertSame('off', $page->locator('#ctrl_headline')->getAttribute('autocomplete'));

        $last = $options->count() - 1;

        // The arrow keys move through the list and wrap around
        $this->assertSame(0, $selected());

        $keyboard->press('ArrowDown');
        $this->assertSame(1, $selected());

        $keyboard->press('ArrowUp');
        $keyboard->press('ArrowUp');

        $this->assertSame($last, $selected());

        // The list follows the caret
        $keyboard->press('ArrowLeft');
        $options->first()->waitFor();

        for ($i = 0; $i < 5; ++$i) {
            $keyboard->press('ArrowLeft');
        }

        $this->waitUntilClosed($backend, self::FIELD_OPTION);

        for ($i = 0; $i < 6; ++$i) {
            $keyboard->press('ArrowRight');
        }

        $options->first()->waitFor();

        // Selected text does not count as caret
        $keyboard->press('Shift+ArrowLeft');

        $this->waitUntilClosed($backend, self::FIELD_OPTION);

        $keyboard->press('ArrowRight');
        $options->first()->waitFor();

        // Escape closes the list and keeps the text
        $keyboard->press('Escape');

        $this->waitUntilClosed($backend, self::FIELD_OPTION);
        $this->assertSame('{{link', $page->locator('#ctrl_headline')->inputValue());
    }

    public function testTextFieldInsertionCanBeUndone(): void
    {
        $backend = $this->openTextElement();
        $page = $backend->page();

        $headline = $page->locator('#ctrl_headline');
        $headline->click();

        $page->keyboard()->type('Read {{link_u');
        $page->locator(self::FIELD_OPTION)->first()->waitFor();
        $page->keyboard()->press('Enter');

        $this->assertSame('Read {{link_url::}}', $headline->inputValue());

        $page->keyboard()->press('ControlOrMeta+z');
        $this->assertSame('Read {{link_u', $headline->inputValue());
    }

    public function testRichTextEditorInsertsTheSelectedInsertTag(): void
    {
        $backend = $this->openTextElement();

        $editor = $backend->richTextEditor('text');
        $editor->focus();
        $editor->moveCaretToEnd();
        $editor->type(' {{link_u');

        $this->selectInEditor($backend, '{{link_url::*}}');

        $editor->type('1');
        $this->assertSame('Foo {{link_url::1}}', $this->text($editor->body()));

        $backend->submitForm('Save');

        $editor = $backend->richTextEditor('text');
        $editor->waitForInitialization();

        $this->assertSame('Foo {{link_url::1}}', $this->text($editor->body()));
    }

    public function testRichTextEditorScrollsToTheSelectedInsertTag(): void
    {
        $backend = $this->openTextElement();
        $page = $backend->page();

        $editor = $backend->richTextEditor('text');
        $editor->focus();
        $editor->moveCaretToEnd();
        $editor->type(' {{');

        // The item under the mouse pointer must not be selected when the list scrolls
        $page->locator(self::EDITOR_OPTION)->nth(3)->hover();

        for ($i = 0; $i < 20; ++$i) {
            $page->keyboard()->press('ArrowDown');
        }

        $page->waitForFunction(
            <<<'JS'
                () => {
                    const items = [...document.querySelectorAll('.tox-autocompleter [role="menuitem"]')];
                    const active = items.findIndex((item) => item.matches('.tox-collection__item--active'));
                    const item = items[active].getBoundingClientRect();
                    const list = items[active].closest('[role="menu"]').getBoundingClientRect();

                    return active >= 20 && item.top >= list.top && item.bottom <= list.bottom;
                }
                JS,
        );

        $this->addToAssertionCount(1);
    }

    public function testRichTextEditorMenuInsertsAnInsertTag(): void
    {
        $backend = $this->openTextElement();
        $page = $backend->page();

        $editor = $backend->richTextEditor('text');
        $editor->focus();
        $editor->moveCaretToEnd();

        $page->locator('.tox-menubar button:has-text("Insert tags")')->click();
        $page->locator('.tox-menu [role="menuitem"]:has-text("Articles")')->click();
        $page->locator('.tox-menu [role="menuitem"]:has-text("URL")')->click();

        $editor->type('1');
        $this->assertSame('Foo{{article_url::1}}', $this->text($editor->body()));
    }

    public function testListWizardKeepsTheKeysInTheList(): void
    {
        $backend = $this->openElement('content_list', '#ctrl_listitems');
        $keyboard = $backend->page()->keyboard();

        $rows = $backend->page()->locator('#ctrl_listitems li[data-contao--list-wizard-target="row"]');
        $count = $rows->count();

        $editor = $backend->inlineRichTextEditor($rows->nth(1)->locator(':scope > .inline-rte'));
        $editor->focus();
        $editor->moveCaretToEnd();
        $editor->type(' {{link_u');

        // Enter selects the insert tag instead of adding an item
        $this->selectInEditor($backend, '{{link_url::*}}');

        $editor->type('1');
        $this->assertSame('Bar {{link_url::1}}', $this->text($editor->body()));
        $this->assertSame($count, $rows->count());

        // Escape closes the list but not the editor
        $editor->moveCaretToEnd();
        $editor->type(' {{link_u');

        $backend->page()->locator(self::EDITOR_OPTION)->first()->waitFor();
        $keyboard->press('Escape');

        $this->waitUntilClosed($backend, self::EDITOR_OPTION);

        $editor->waitForFocus();

        // Enter adds an item again once the list is closed
        $keyboard->press('Enter');
        $rows->nth($count)->waitFor();

        $backend->submitForm('Save');
        $this->assertStringContainsString('Bar {{link_url::1}}', $rows->nth(1)->locator(':scope > input')->inputValue());
    }

    public function testTableWizardKeepsTheKeysInTheList(): void
    {
        $backend = $this->openElement('content_table', '#ctrl_tableitems');
        $keyboard = $backend->page()->keyboard();

        $cell = $backend->page()->locator('#ctrl_tableitems .table-wizard-row')->nth(1)->locator('.table-wizard-cell')->nth(1);

        $editor = $backend->inlineRichTextEditor($cell->locator('.inline-rte'));
        $editor->focus();
        $editor->moveCaretToEnd();
        $editor->type(' {{link_');

        $backend->page()->locator(self::EDITOR_OPTION)->first()->waitFor();

        // The arrow keys move through the list instead of leaving the cell
        $keyboard->press('ArrowDown');
        $editor->waitForFocus();
        $keyboard->press('ArrowUp');

        $editor->waitForFocus();

        $editor->type('u');

        $this->selectInEditor($backend, '{{link_url::*}}');

        $editor->type('1');
        $this->assertSame('Ipsum {{link_url::1}}', $this->text($editor->body()));

        $backend->submitForm('Save');
        $this->assertStringContainsString('Ipsum {{link_url::1}}', $cell->locator('textarea')->inputValue());
    }

    private function openTextElement(): BackendBrowser
    {
        self::managedEdition()->resetDatabase(new FixtureSet([
            self::fixtureDirectory().'/'.self::FIXTURE_USERS,
            self::fixtureDirectory().'/'.self::FIXTURE_DEFAULT,
            self::fixtureDirectory().'/content.yaml',
        ]));

        return $this->openElement('content_foo', '#ctrl_headline');
    }

    private function openElement(string $fixture, string $field): BackendBrowser
    {
        $path = self::managedEdition()->database()->fixtures()->interpolate('/contao?do=article&table=tl_content&id={'.$fixture.'}&act=edit');

        $backend = $this->login(path: $path);
        $backend->waitFor($field);

        return $backend;
    }

    private function selectInEditor(BackendBrowser $backend, string $snippet): void
    {
        $page = $backend->page();
        $page->locator(\sprintf('%s--active:has-text("%s")', self::EDITOR_OPTION, $snippet))->waitFor();
        $page->keyboard()->press('Enter');

        $this->waitUntilClosed($backend, self::EDITOR_OPTION);
    }

    private function waitUntilClosed(BackendBrowser $backend, string $selector): void
    {
        $backend->page()->locator($selector)->first()->waitFor(['state' => 'hidden']);
    }

    private function text(LocatorInterface $body): string
    {
        return trim(str_replace("\u{a0}", ' ', $body->innerText()));
    }
}
