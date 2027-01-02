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
use Contao\InstallationRecipe\Fixture\FixtureSet;

class DirectPasteTest extends AbstractContaoMonorepoE2ETestCase
{
    use BackendTestTrait;

    private const string IMAGE_SIZES = '/contao?do=themes&table=tl_image_size&id={theme_editorial}';

    public function testPastesDirectlyIfThereIsOnlyOneParent(): void
    {
        $this->loadFixtures('direct_paste');

        $backend = $this->submitOperation(self::IMAGE_SIZES, 'Teaser image', 'Copy');

        $this->assertStringContainsString('act=edit', $backend->page()->url());

        $database = self::managedEdition()->database();
        $theme = $database->fixtures()->value('theme_editorial');

        $this->assertSame(2, (int) $database->connection()->fetchOne('SELECT COUNT(*) FROM tl_image_size WHERE pid = ?', [$theme]));
    }

    public function testShowsThePasteButtonWhenMoving(): void
    {
        $this->loadFixtures('direct_paste');

        $backend = $this->submitOperation(self::IMAGE_SIZES, 'Teaser image', 'Move');

        $this->assertWaitsForPaste($backend, 'tl_image_size');
    }

    public function testShowsThePasteButtonIfThereAreMultipleParents(): void
    {
        $this->loadFixtures('direct_paste', 'direct_paste_themes');

        $backend = $this->submitOperation(self::IMAGE_SIZES, 'Teaser image', 'Copy');

        $this->assertWaitsForPaste($backend, 'tl_image_size');
    }

    public function testShowsThePasteButtonIfTheTableHasASortingColumn(): void
    {
        $this->loadFixtures('direct_paste');

        $backend = $this->submitOperation('/contao?do=article&ptg=all&state=1', 'Main article', 'Copy');

        $this->assertWaitsForPaste($backend, 'tl_article');
    }

    private function loadFixtures(string ...$fixtures): void
    {
        self::managedEdition()->resetDatabase(new FixtureSet(array_map(
            static fn (string $name): string => self::fixtureDirectory().'/'.$name.'.yaml',
            ['users', ...$fixtures],
        )));
    }

    private function submitOperation(string $path, string $label, string $operation): BackendBrowser
    {
        $backend = $this->login();
        $backend->visit(self::managedEdition()->database()->fixtures()->interpolate($path));

        $record = $backend->page()->locator('[data-contao--operations-menu-record-id-value]:has-text("'.$label.'")');
        $backend->submitRecordOperation($record, $operation);

        return $backend;
    }

    private function assertWaitsForPaste(BackendBrowser $backend, string $table): void
    {
        $this->assertStringNotContainsString('act=edit', $backend->page()->url());
        $this->assertGreaterThan(0, $backend->page()->locator('button img[src*="/pasteinto."], button img[src*="/pasteafter."]')->count());
        $this->assertSame(1, (int) self::managedEdition()->database()->connection()->fetchOne("SELECT COUNT(*) FROM $table"));

        $backend->visit('/contao?do=article&clipboard=1');
    }
}
