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
use PHPUnit\Framework\Attributes\DataProvider;

class DatePickerTest extends AbstractContaoMonorepoE2ETestCase
{
    use BackendTestTrait;

    #[DataProvider('provideDateFormats')]
    public function testSelectsADateInTheConfiguredFormat(string $format, string $value, string $expected): void
    {
        $backend = $this->openContentElement();

        $page = $backend->page();
        $page->locator('#toggle_start')->evaluate('(el, format) => el.setAttribute("data-contao--date-picker-format-value", format)', $format);
        $page->locator('#ctrl_start')->fill($value);
        $page->locator('#toggle_start')->click();

        $this->assertSame('7', $page->locator('.air-datepicker-cell.-day-.-selected-')->innerText());

        $page->locator('.air-datepicker-cell.-day-:not(.-other-month-)')->filter(['hasText' => '24'])->click();
        $page->locator('.air-datepicker-button')->click();
        $page->locator('.air-datepicker')->waitFor(['state' => 'detached']);

        $this->assertSame($expected, $page->locator('#ctrl_start')->inputValue());
    }

    public static function provideDateFormats(): iterable
    {
        yield ['Y-m-d H:i', '2024-03-07 14:05', '2024-03-24 14:05'];
        yield ['d.m.Y H:i', '07.03.2024 14:05', '24.03.2024 14:05'];
        yield ['n/j/y g:i A', '3/7/24 2:05 PM', '3/24/24 2:05 PM'];
        yield ['n/j/y g:i A', '3/7/24 12:05 AM', '3/24/24 12:05 AM'];
        yield ['YmdHi', '202403071405', '202403241405'];
    }

    #[DataProvider('provideTypedValues')]
    public function testKeepsTheTypedValueUntilADateIsSelected(string $value): void
    {
        $backend = $this->openContentElement();

        $page = $backend->page();
        $page->locator('#ctrl_start')->fill($value);
        $page->locator('#ctrl_start')->evaluate('input => { input.blur(); input.onchange = () => { input.dataset.changed = "1"; }; }');
        $page->locator('#toggle_start')->click();
        $page->locator('.air-datepicker')->waitFor();
        $page->locator('#toggle_start')->click();
        $page->locator('#toggle_start[aria-expanded="false"]')->waitFor();

        $this->assertSame($value, $page->locator('#ctrl_start')->inputValue());
        $this->assertNull($page->locator('#ctrl_start')->getAttribute('data-changed'));
    }

    public function testSendsTheChangeEventOfATypedValue(): void
    {
        $page = $this->openContentElement()->page();
        $page->locator('#ctrl_start')->evaluate('input => { input.onchange = () => { input.dataset.changed = "1"; }; }');
        $page->locator('#ctrl_start')->pressSequentially('2024-03-07 14:05');
        $page->locator('#toggle_start')->click();
        $page->locator('#ctrl_start')->press('Escape');
        $page->locator('.air-datepicker')->waitFor(['state' => 'detached']);

        $this->assertSame('1', $page->locator('#ctrl_start')->getAttribute('data-changed'));
    }

    public function testClosesTheDatePickerIfTheSelectedDateIsClicked(): void
    {
        $page = $this->openContentElement()->page();
        $page->locator('#toggle_start')->evaluate('el => { el.setAttribute("data-contao--date-picker-type-value", "date"); el.setAttribute("data-contao--date-picker-format-value", "Y-m-d"); }');
        $page->locator('#ctrl_start')->fill('2024-03-07');
        $page->locator('#toggle_start')->click();
        $page->locator('.air-datepicker-cell.-day-.-selected-')->click();
        $page->locator('.air-datepicker')->waitFor(['state' => 'detached']);

        $this->assertSame('2024-03-07', $page->locator('#ctrl_start')->inputValue());
    }

    public function testUsesTheFormatOfACustomRgxp(): void
    {
        $page = $this->openContentElement()->page();
        $page->locator('#ctrl_date_picker_custom')->fill('07.03.2024');
        $page->locator('#ctrl_date_picker_custom')->evaluate('input => { input.blur(); input.onchange = () => { input.dataset.changed = "1"; }; }');
        $page->locator('#toggle_date_picker_custom')->click();
        $page->locator('.air-datepicker-cell.-day-:not(.-other-month-)')->filter(['hasText' => '24'])->click();
        $page->locator('#toggle_date_picker_custom[aria-expanded="false"]')->waitFor();

        $this->assertSame('24.03.2024', $page->locator('#ctrl_date_picker_custom')->inputValue());
        $this->assertSame('1', $page->locator('#ctrl_date_picker_custom')->getAttribute('data-changed'));
    }

    public function testUsesTheOptionsOfTheTemplate(): void
    {
        $page = $this->openContentElement()->page();
        $page->locator('#toggle_start')->evaluate('el => el.setAttribute("data-contao--date-picker-options-value", JSON.stringify({ minutesStep: 15 }))');
        $page->locator('#toggle_start')->click();

        $this->assertSame('15', $page->locator('.air-datepicker-time input[name="minutes"]')->getAttribute('step'));
    }

    public static function provideTypedValues(): iterable
    {
        yield 'no date' => ['foobar'];
        yield 'impossible day' => ['2026-02-31 12:00'];
        yield 'impossible time' => ['2026-02-03 25:61'];
        yield 'without leading zeros' => ['2026-2-3 9:05'];
    }

    public function testOnlyClosesTheDatePickerIfEscapeIsPressedInAModal(): void
    {
        $fixtures = self::managedEdition()->database()->fixtures();
        $page = $this->login(path: $fixtures->interpolate('/contao?do=article&table=tl_content&id={article_microsite_home}'))->page();

        $edit = $page->locator('.tl_header a.edit:visible')->first();
        $edit->evaluate('(link, href) => link.href = href', $fixtures->interpolate('/contao?do=article&table=tl_content&act=edit&id={content_list}'));
        $edit->click();

        $frame = $page->frameLocator('.simple-modal iframe');
        $frame->locator('#toggle_date_picker_time')->click();
        $frame->locator('.air-datepicker')->waitFor();
        $frame->locator('#ctrl_date_picker_time')->press('Escape');
        $frame->locator('.air-datepicker')->waitFor(['state' => 'detached']);

        $this->assertTrue($page->locator('.simple-modal')->evaluate('modal => modal.isConnected && modal.open !== false'));
    }

    public function testAppliesTheCurrentTimeAndSavesIt(): void
    {
        $backend = $this->openContentElement();

        $page = $backend->page();
        $page->locator('#toggle_date_picker_time')->click();
        $page->locator('.air-datepicker-button')->click();
        $page->locator('.air-datepicker')->waitFor(['state' => 'detached']);

        $value = $page->locator('#ctrl_date_picker_time')->inputValue();
        $this->assertMatchesRegularExpression('/^\d{2}:\d{2}$/', $value);

        $backend->submitForm('Save');

        $this->assertSame($value, $page->locator('#ctrl_date_picker_time')->inputValue());
    }

    public function testChangesOnlyTheTimeOfAFilledField(): void
    {
        $page = $this->openContentElement()->page();
        $page->locator('#ctrl_date_picker_time')->fill('14:05');
        $page->locator('#ctrl_date_picker_time')->evaluate('input => { input.onchange = () => { input.dataset.changed = "1"; }; }');
        $page->locator('#toggle_date_picker_time')->click();
        $page->locator('.air-datepicker-time input[name="hours"]')->click();
        $page->locator('.air-datepicker-button')->click();
        $page->locator('#toggle_date_picker_time[aria-expanded="false"]')->waitFor();

        $this->assertMatchesRegularExpression('/^1[12]:05$/', $page->locator('#ctrl_date_picker_time')->inputValue());
        $this->assertSame('1', $page->locator('#ctrl_date_picker_time')->getAttribute('data-changed'));
    }

    public function testAppliesATypedTime(): void
    {
        $page = $this->openContentElement()->page();
        $page->locator('#toggle_date_picker_time')->click();
        $page->locator('.air-datepicker')->waitFor();
        $page->locator('#ctrl_date_picker_time')->fill('09:30');
        $page->locator('.air-datepicker-button')->click();
        $page->locator('.air-datepicker')->waitFor(['state' => 'detached']);

        $this->assertSame('09:30', $page->locator('#ctrl_date_picker_time')->inputValue());
    }

    public function testOpensAboveTheButtonIfThereIsNoSpaceBelow(): void
    {
        $page = $this->openContentElement()->page();

        $button = $page->locator('#toggle_date_picker_time');
        $button->evaluate('button => { document.body.style.paddingTop = "1000px"; window.scrollTo(0, button.getBoundingClientRect().bottom + window.scrollY - window.innerHeight + 5); button.click(); }');

        $page->locator('.air-datepicker')->waitFor();
        $page->waitForFunction('() => document.querySelector(".air-datepicker").getBoundingClientRect().bottom <= document.querySelector("#toggle_date_picker_time").getBoundingClientRect().top');

        $this->assertTrue($page->locator('.air-datepicker')->isVisible());
    }

    public function testUsesTheDocumentLanguage(): void
    {
        $backend = $this->openContentElement();

        $page = $backend->page();
        $page->evaluate('() => { document.documentElement.lang = "de"; }');
        $page->locator('#toggle_start')->evaluate('el => el.setAttribute("data-contao--date-picker-first-day-value", "1")');
        $page->locator('#ctrl_start')->fill('2024-03-07 14:05');
        $page->locator('#toggle_start')->click();

        $this->assertStringContainsString('März', $page->locator('.air-datepicker-nav--title')->innerText());
        $this->assertSame('mo', strtolower($page->locator('.air-datepicker-body--day-name >> nth=0')->innerText()));
    }

    private function openContentElement(): BackendBrowser
    {
        $backend = $this->login(path: self::managedEdition()->database()->fixtures()->interpolate('/contao?do=article&table=tl_content&act=edit&id={content_list}'));
        $legend = $backend->page()->locator('fieldset.collapsed:has(#ctrl_start) legend button');

        if ($legend->count()) {
            $legend->click();
        }

        return $backend;
    }
}
