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
use Contao\E2eTesting\ManagedEdition\ManagedEditionConfig;
use Contao\E2eTests\AbstractContaoMonorepoE2ETestCase;
use Contao\InstallationRecipe\Fixture\FixtureSet;
use PHPUnit\Framework\Attributes\DataProvider;

class SortableListTest extends AbstractContaoMonorepoE2ETestCase
{
    use BackendTestTrait {
        createApplicationConfig as private createBackendConfig;
    }

    #[DataProvider('dragProvider')]
    public function testDragReordersTheListAndPersists(int $from, int $to, array $expected): void
    {
        $backend = $this->openList();

        $this->drag($backend, $from, $to);
        $this->assertSame($expected, \array_slice($this->titles($backend), 0, 4));

        $backend->visit('/contao?do=form');
        $this->assertSame($expected, \array_slice($this->titles($backend), 0, 4));
        $this->assertCount(5, $this->titles($backend));
    }

    public static function dragProvider(): iterable
    {
        yield 'to the top' => [2, 0, ['Form 03', 'Form 01', 'Form 02', 'Form 04']];
        yield 'downwards' => [0, 2, ['Form 02', 'Form 03', 'Form 01', 'Form 04']];
        yield 'upwards' => [3, 1, ['Form 01', 'Form 04', 'Form 02', 'Form 03']];
    }

    public function testDragToTheTopOfTheSecondPageStaysOnThatPage(): void
    {
        $backend = $this->openList();
        $backend->visit('/contao?do=form&lp=2');

        $this->assertSame(['Form 06', 'Form 07', 'Form 08'], $this->titles($backend));

        $this->drag($backend, 2, 0);

        $backend->visit('/contao?do=form');
        $this->assertSame(['Form 08', 'Form 06', 'Form 07'], $this->titles($backend));
    }

    public function testKeyboardSortingRetainsFocusAndPersists(): void
    {
        $expected = ['Form 02', 'Form 01', 'Form 03'];
        $backend = $this->openList();

        $this->recordMoves($backend);

        $handle = $backend->page()->locator('.tl_listing tr:has-text("Form 01") .drag-handle');
        $handle->press('ArrowDown');

        $this->waitForMove($backend);

        $this->assertSame($expected, \array_slice($this->titles($backend), 0, 3));
        $this->assertTrue($handle->evaluate('el => el === document.activeElement'));

        $backend->visit('/contao?do=form');
        $this->assertSame($expected, \array_slice($this->titles($backend), 0, 3));
    }

    public function testFailedMoveRestoresTheList(): void
    {
        $backend = $this->openList();
        $titles = $this->titles($backend);

        $backend->page()->evaluate("() => { window.fetch = async () => new Response('', {status: 403}); }");

        $rows = $backend->page()->locator('.tl_listing tr[data-id]');
        $rows->nth(2)->locator('.drag-handle')->dragTo($rows->nth(0));

        $backend->waitFor('[data-contao--message-outlet-target="message"]:has-text("The record could not be moved.")');
        $this->assertSame($titles, $this->titles($backend));
    }

    public function testHidesTheDragHandlesWhileSearching(): void
    {
        $backend = $this->openList();
        $this->assertSame(5, $this->countHandles($backend));

        $this->search($backend, 'Form 03');

        $backend->page()->waitForFunction("document.querySelectorAll('.tl_listing tbody tr').length === 1");
        $this->assertSame(0, $this->countHandles($backend));

        $this->search($backend, '');

        $backend->page()->waitForFunction("document.querySelectorAll('.tl_listing tbody tr').length === 5");
        $this->assertSame(5, $this->countHandles($backend));
    }

    public function testHidesTheDragHandlesWithoutPermission(): void
    {
        $backend = $this->openList('forms_reader');

        $this->assertSame(['Form 01', 'Form 02', 'Form 03'], $this->titles($backend));
        $this->assertSame(0, $this->countHandles($backend));

        $status = $backend->page()->evaluate(
            <<<'JS'
                async () => {
                    const [first, , last] = [...document.querySelectorAll('.tl_listing tbody tr')].map(el => el.getAttribute('data-contao--operations-menu-record-id-value'));
                    const token = document.querySelector('input[name="REQUEST_TOKEN"]').value;
                    const response = await fetch(`/contao?do=form&act=cut&id=${last}&pid=${first}&mode=1&rt=${token}`, {headers: {'X-Requested-With': 'XMLHttpRequest'}});
                    return response.status;
                }
                JS,
        );

        $this->assertSame(403, $status);

        $backend->visit('/contao?do=form');
        $this->assertSame(['Form 01', 'Form 02', 'Form 03'], $this->titles($backend));
    }

    public function testCopiesTheLastRecordToTheEnd(): void
    {
        $backend = $this->openList();
        $backend->visit('/contao?do=form&lp=2');

        $record = $backend->page()->locator('.tl_listing tbody tr:has-text("Form 08")');

        $backend->submitRecordOperation($record, 'Duplicate');
        $backend->submitForm('Save and close');

        $this->assertSame(['Form 06', 'Form 07', 'Form 08', 'Form 08'], $this->titles($backend));
        $this->assertStringContainsString('(copy)', $backend->page()->locator('.tl_listing tbody tr')->last()->innerText());
    }

    public function testDragReordersAListWithColumns(): void
    {
        $backend = $this->openList();
        $backend->visit('/contao?do=member');

        $this->assertSame(
            $backend->page()->locator('.tl_listing thead th')->count(),
            $backend->page()->locator('.tl_listing tbody tr')->first()->locator(':scope > td')->count(),
        );

        $this->drag($backend, 2, 0);

        $backend->visit('/contao?do=member');
        $members = $backend->page()->evaluate("[...document.querySelectorAll('.tl_listing tbody tr')].map(el => el.innerText.match(/\\b0[1-3]\\b/)?.[0])");
        $this->assertSame(['03', '01', '02'], $members);
    }

    public function testHidesTheDragHandlesIfTheTableIsNotSortable(): void
    {
        $backend = $this->openList();
        $backend->visit('/contao?do=mgroup');

        $this->assertMatchesRegularExpression('/Group 02.*Group 01/s', $backend->page()->locator('.tl_listing')->innerText());
        $this->assertSame(0, $this->countHandles($backend));
    }

    public function testKeepsCustomGroupHeaders(): void
    {
        $backend = $this->openList();
        $backend->visit('/contao?do=calendar');

        $this->assertMatchesRegularExpression('/Category B.*Beta.*Category A.*Alpha/s', $backend->page()->locator('.tl_listing')->innerText());
        $this->assertSame(0, $this->countHandles($backend));
    }

    public function testHidesTheDragHandlesIfThereAreMultipleSortingFields(): void
    {
        $backend = $this->openList();
        $backend->visit('/contao?do=group');

        $this->assertMatchesRegularExpression('/Forms \| Read.*Another group/s', $backend->page()->locator('.tl_listing')->innerText());
        $this->assertSame(0, $this->countHandles($backend));
    }

    public function testHidesTheDragHandlesWhenEditingMultipleRecords(): void
    {
        $backend = $this->openList();
        $backend->visit('/contao?do=form&act=select');

        $this->assertCount(5, $this->titles($backend));
        $this->assertSame(0, $this->countHandles($backend));
    }

    protected static function createApplicationConfig(): ManagedEditionConfig
    {
        $directory = self::projectDirectory().'/tests/E2E/Fixtures/SortableList';

        $recipe = self::createBackendConfig()->recipe->withConfigFile($directory.'/config.yaml');

        return ManagedEditionConfig::create($recipe, self::projectDirectory())
            ->withDcaFile($directory.'/tl_calendar.php')
            ->withDcaFile($directory.'/tl_form.php')
            ->withDcaFile($directory.'/tl_member.php')
            ->withDcaFile($directory.'/tl_member_group.php')
            ->withDcaFile($directory.'/tl_user_group.php')
        ;
    }

    private function openList(string $user = 'kevin_jones'): BackendBrowser
    {
        self::managedEdition()->resetDatabase(new FixtureSet([
            self::fixtureDirectory().'/users.yaml',
            self::fixtureDirectory().'/sortable_list.yaml',
        ]));

        $backend = $this->login($user, path: '/contao?do=form');
        $backend->visit('/contao?do=form&lp=1');
        $backend->waitFor('.tl_listing tbody');

        return $backend;
    }

    private function drag(BackendBrowser $backend, int $from, int $to): void
    {
        $rows = $backend->page()->locator('.tl_listing tr[data-id]');

        $this->recordMoves($backend);

        $rows->nth($from)->locator('.drag-handle')->dragTo($rows->nth($to));

        $this->waitForMove($backend);
    }

    private function recordMoves(BackendBrowser $backend): void
    {
        $backend->page()->evaluate(
            <<<'JS'
                () => {
                    window.moves = [];
                    const originalFetch = window.fetch;
                    window.fetch = async (...args) => {
                        const response = await originalFetch(...args);
                        if (new URL(args[0], location.href).searchParams.get('act') === 'cut') window.moves.push(response.status);
                        return response;
                    };
                }
                JS,
        );
    }

    private function waitForMove(BackendBrowser $backend): void
    {
        $backend->page()->waitForFunction('window.moves.length === 1');
        $this->assertSame([303], $backend->page()->evaluate('window.moves'));
    }

    private function search(BackendBrowser $backend, string $keyword): void
    {
        $backend->page()->locator('input[name="tl_value"]')->fill($keyword);
        $backend->page()->locator('input[name="tl_value"]')->press('Enter');
    }

    private function countHandles(BackendBrowser $backend): int
    {
        return $backend->page()->locator('.tl_listing .drag-handle')->count();
    }

    /**
     * @return list<string>
     */
    private function titles(BackendBrowser $backend): array
    {
        return $backend->page()->evaluate("[...document.querySelectorAll('.tl_listing tbody tr')].map(el => el.innerText.match(/Form \\d+/)?.[0])");
    }
}
