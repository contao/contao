<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\E2eTests\Backend\ContentElement;

use Contao\E2eTesting\Browser\BrowserOptions;
use Contao\E2eTests\AbstractContaoMonorepoE2ETestCase;
use Contao\E2eTests\Backend\BackendTestTrait;

class ElementTypePickerTest extends AbstractContaoMonorepoE2ETestCase
{
    use BackendTestTrait;

    public function testCreatesAnElementOfTheChosenType(): void
    {
        $database = self::managedEdition()->database();
        $fixtures = $database->fixtures();

        $database->connection()->delete('tl_content', ['pid' => $fixtures->value('article_string_mount_home', 'id'), 'ptable' => 'tl_article']);
        $database->connection()->update('tl_user', ['jsonData' => null], ['id' => $fixtures->value('kevin_jones')]);

        [$backend] = $this->openArticle($fixtures, 'article_string_mount_home');
        $page = $backend->page();

        $backend->clickButton('.append-record');
        $backend->waitFor('.element-types .favorites .type[value="headline"]');

        // The list starts at the top again after reopening it
        $page->evaluate('document.querySelector(".element-types .types").scrollTop = 500');
        $page->keyboard()->press('Escape');

        $backend->clickButton('.append-record');

        $this->assertSame(0, $page->evaluate('document.querySelector(".element-types .types").scrollTop'));

        $getFavorites = static fn () => $page->evaluate('[...document.querySelectorAll(".element-types .favorites .type")].map((type) => type.value)');
        $getFocus = static fn () => $page->evaluate('`${document.activeElement.className} ${document.activeElement.value}`');

        $this->assertSame(['headline', 'text', 'image'], $getFavorites());

        $page->locator('.element-types .favorites .favorite[value="text"]')->click();

        $this->assertSame(['headline', 'image'], $getFavorites());
        $this->assertSame('favorite text', $getFocus());

        $page->locator('.element-types .favorite[value="text"]')->click();

        $this->assertSame(['headline', 'text', 'image'], $getFavorites());

        $page->locator('.element-types input')->press('ArrowDown');

        $this->assertSame('type headline', $getFocus());

        $page->keyboard()->press('ArrowDown');

        $this->assertSame('type text', $getFocus());

        $page->keyboard()->press('ArrowUp');

        $this->assertSame('type headline', $getFocus());

        $page->locator('.element-types input')->fill('headl');
        $page->locator('.element-types input')->press('Enter');

        $backend->waitForNavigation(static fn () => $page->keyboard()->press('Enter'));

        $this->assertSame('headline', $page->locator('#ctrl_type')->inputValue());
        $this->assertStringContainsString('act=edit', $page->url());

        $backend->clickButton('.element-type > button');
        $backend->waitFor('.element-types .favorites .type[value="headline"][aria-current="true"]');

        $page->locator('.element-types .type[value="html"]')->click();
        $backend->waitFor('textarea[name="html"]');

        $this->assertSame('html', $page->locator('#ctrl_type')->inputValue());
    }

    public function testAppendsAnElementOnTheLastPageOnly(): void
    {
        $database = self::managedEdition()->database();
        $connection = $database->connection();

        $fixtures = $database->fixtures();
        $articleId = (int) $fixtures->value('article_string_mount_home', 'id');

        $connection->update('tl_user', ['jsonData' => null], ['id' => $fixtures->value('kevin_jones')]);
        $connection->delete('tl_content', ['pid' => $articleId, 'ptable' => 'tl_article']);

        for ($i = 1; $i <= 31; ++$i) {
            $connection->insert('tl_content', [
                'pid' => $articleId,
                'ptable' => 'tl_article',
                'sorting' => $i * 128,
                'tstamp' => time(),
                'type' => 31 === $i ? 'text' : 'html',
            ]);
        }

        [$backend] = $this->openArticle($fixtures, 'article_string_mount_home');

        $page = $backend->page();
        $appendRow = $page->locator('.append-record');

        // The panel reloads the list in a Turbo frame
        $select = static function (string $name, string $value, int $count) use ($page): void {
            $page->locator('select[name="'.$name.'"]')->selectOption($value, ['force' => true]);
            $page->waitForFunction('(count) => document.querySelectorAll(".tl_content").length === count', $count);
        };

        $this->assertSame(0, $appendRow->count());

        $select('type', 'text', 1);

        $this->assertSame(0, $appendRow->count());

        $select('type', 'tl_type', 30);
        $select('tl_limit', '30,30', 1);

        $this->assertSame(1, $appendRow->count());

        $backend->clickButton('.append-record');
        $backend->waitFor('.element-types .favorites .type[value="headline"]');
        $backend->waitForNavigation(static fn () => $page->locator('.element-types .favorites .type[value="headline"]')->click());

        $this->assertSame('headline', $connection->fetchOne('SELECT type FROM tl_content WHERE pid=? AND ptable=? ORDER BY sorting DESC LIMIT 1', [$articleId, 'tl_article']));
    }

    public function testOpensAtTheFieldWithoutScrollingThePage(): void
    {
        $database = self::managedEdition()->database();
        $connection = $database->connection();

        $fixtures = $database->fixtures();

        $connection->update('tl_user', ['jsonData' => null], ['id' => $fixtures->value('kevin_jones')]);
        $connection->insert('tl_content', ['pid' => $fixtures->value('article_string_mount_home', 'id'), 'ptable' => 'tl_article', 'tstamp' => time(), 'type' => 'list']);

        $backend = $this->login(options: BrowserOptions::create()->withViewport(1280, 720), path: '/contao?do=article&table=tl_content&act=edit&id='.$connection->lastInsertId());
        $page = $backend->page();

        $backend->clickButton('.element-type > button');
        $backend->waitFor('.element-types .type[aria-current="true"]');

        $page->waitForFunction('() => document.querySelector(".element-types .types").scrollTop > 0');

        $this->assertSame(0, (int) $page->evaluate('window.scrollY'));
        $this->assertTrue($page->evaluate('Math.abs(document.querySelector(".element-types").getBoundingClientRect().left - document.querySelector(".element-type > button").getBoundingClientRect().left) < 1'));
        $this->assertTrue($page->evaluate('Math.abs(document.querySelector(".element-types").getBoundingClientRect().width - document.querySelector(".element-type > button").getBoundingClientRect().width) < 1'));
    }
}
