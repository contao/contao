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
use Contao\E2eTesting\Browser\BrowserType;
use Contao\E2eTests\AbstractContaoMonorepoE2ETestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Uid\Uuid;

class BackendTest extends AbstractContaoMonorepoE2ETestCase
{
    use BackendTestTrait;

    public function testBackendLoginRedirect(): void
    {
        $backend = self::managedEdition()->createBackendBrowser(BrowserType::Chromium);
        $backend->visit('/contao');

        $this->assertMatchesRegularExpression('#/contao/login(?:$|\?)#', $backend->page()->url());
    }

    #[DataProvider('loginLanguageProvider')]
    public function testFailedLoginUsesAcceptedLanguage(string $acceptLanguage, string $message): void
    {
        $options = BrowserOptions::create()->withAcceptLanguage($acceptLanguage);

        $backend = self::managedEdition()->createBackendBrowser(BrowserType::Chromium, options: $options);
        $backend->visit('/contao/login');
        $backend->submitLogin('k.jones', 'wrong');

        $this->assertSelectorTextContains('.tl_error', $message);
    }

    public function testAuthenticatesAConfiguredRole(): void
    {
        $this->login('user_content_editor');

        $this->assertSelectorTextContains('h1', 'Dashboard');
        $this->assertSelectorTextContains('#tmenu', 'content-editor');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function loginLanguageProvider(): iterable
    {
        yield 'German' => ['de', 'Anmeldung fehlgeschlagen'];
        yield 'English' => ['en', 'Login failed'];
    }

    public function testCreatesAMinimalWebsite(): void
    {
        $options = BrowserOptions::create()->withViewport(1440, 1200);

        $backend = $this->login(options: $options);

        $this->assertSelectorTextContains('h1', 'Dashboard');

        $this->createTheme($backend);
        $this->createLayout($backend);
        $this->createPages($backend);
        $this->createContent($backend, $this->registerDummyImage());

        $backend->visit('/');
        $backend->waitFor('h1');

        $this->assertSelectorTextContains('h1', 'Headline');
        $this->assertSelectorTextContains('p', 'Lorem ipsum dolor sit amet.');
        $this->assertSelectorExists('img[src*="dummy.jpg"]');
    }

    private function createTheme(BackendBrowser $backend): void
    {
        $backend->clickLink('Themes');
        $backend->submitNew();

        $backend->submitForm(
            'Save and close',
            [
                'name' => 'Theme',
                'author' => 'Playwright',
            ],
        );
    }

    private function createLayout(BackendBrowser $backend): void
    {
        $backend->clickTitlePrefix('Edit the page layouts');
        $backend->submitNew();
        $backend->submitForm('Save and close', ['name' => 'Layout']);
    }

    private function createPages(BackendBrowser $backend): void
    {
        $backend->clickLink('Pages');
        $backend->submitNew();
        $backend->submitAction('Paste at the top');

        // The fallback checkbox auto-submits the form, so wait before filling it in
        $backend->waitForNavigation(static fn () => $backend->check('fallback'));

        $layout = self::managedEdition()
            ->database()
            ->connection()
            ->fetchOne('SELECT id FROM tl_layout WHERE name = ?', ['Layout'])
        ;

        $backend->checkAndWaitForAjax('includeLayout');
        $backend->waitFor('select[name="layout"]');
        $backend->select('layout', (string) $layout);
        $backend->check('published');

        $backend->submitForm('Save', [
            'title' => 'Root Page',
            'language' => 'en',
        ]);

        $rootPage = self::managedEdition()
            ->database()
            ->connection()
            ->fetchOne('SELECT id FROM tl_page WHERE title = ?', ['Root Page'])
        ;

        $backend->clickLink('Pages');
        $backend->submitNew();
        $backend->submitAction('Paste into page ID '.$rootPage);
        $backend->check('published');

        $backend->submitForm(
            'Save and close',
            [
                'title' => 'Home',
                'alias' => 'index',
            ],
        );
    }

    private function createContent(BackendBrowser $backend, Uuid $image): void
    {
        $backend->clickLink('Articles');
        $backend->clickButton('.header_toggle');
        $backend->clickTitlePrefix('Edit the content elements');
        $backend->submitNew();
        $backend->submitAction('Paste at the top');
        $backend->selectAndWaitForAjax('type', 'text');
        $backend->waitFor('textarea[name="text"]');
        $backend->checkAndWaitForAjax('addImage');
        $backend->waitFor('#ctrl_singleSRC');
        $backend->fillRichText('text', 'Lorem ipsum dolor sit amet.');

        $this->selectImage($backend, $image);

        $backend->submitForm(
            'Save and close',
            [
                'headline[value]' => 'Headline',
                'headline[unit]' => 'h1',
            ],
        );
    }

    private function selectImage(BackendBrowser $backend, Uuid $image): void
    {
        $backend->page()->locator('#ft_singleSRC')->click();

        $frame = $backend->page()->frameLocator('.modal iframe');
        $folder = $frame->locator('li[data-id="files/images"] a.foldable');

        if (!str_contains((string) $folder->getAttribute('class'), 'foldable--open')) {
            $folder->click();
        }

        $frame->locator(\sprintf('input[value="%s"]', self::DUMMY_IMAGE))->check();

        $backend->page()->locator('.modal .btn.primary')->click();
        $backend->waitFor(\sprintf('#ctrl_singleSRC[value="%s"]', $image->toRfc4122()));
    }
}
