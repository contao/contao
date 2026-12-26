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

use Contao\E2eTesting\Http\HttpBrowserOptions;
use Contao\E2eTesting\ManagedEdition\ManagedEditionConfig;
use Contao\E2eTests\AbstractContaoMonorepoE2ETestCase;
use Contao\E2eTests\Backend\BackendTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

class RichTextEditorTest extends AbstractContaoMonorepoE2ETestCase
{
    use BackendTestTrait {
        createApplicationConfig as private createBackendApplicationConfig;
    }

    #[DataProvider('provideImageSources')]
    public function testImagePickerPreselectsTheCurrentFile(string $path, string $source): void
    {
        $uuid = $this->registerDummyImage($path);
        $id = $this->createTextElement('<p><img src="'.str_replace('%uuid%', (string) $uuid, $source).'" alt="Test"></p>');
        $backend = $this->login(path: '/contao?do=article&table=tl_content&id='.$id.'&act=edit');

        $page = $backend->page();
        $page->waitForFunction('() => window.hugerte?.get("ctrl_text")?.getBody()?.querySelector("img")?.complete');

        $expected = str_replace(' ', '%20', $path);
        $this->assertSame($expected, $page->evaluate('() => hugerte.get("ctrl_text").getBody().querySelector("img").getAttribute("src")'));
        $this->assertGreaterThan(0, $page->evaluate('() => hugerte.get("ctrl_text").getBody().querySelector("img").naturalWidth'));

        $page->evaluate(
            <<<'JS'
                () => {
                    const editor = hugerte.get('ctrl_text');
                    editor.selection.select(editor.getBody().querySelector('img'));
                    editor.execCommand('mceImage');
                }
                JS,
        );

        $page->locator('.tox-browse-url')->click();
        $page->waitForFunction('() => document.querySelector(".modal iframe")?.contentDocument?.querySelector("input[name=picker]")');

        $this->assertSame($expected, $page->evaluate('() => document.querySelector(".modal iframe").contentDocument.querySelector("input[name=picker]:checked")?.value'));

        $page->locator('.modal .btn.primary')->click();
        $page->locator('.modal')->waitFor(['state' => 'detached']);

        $this->assertSame($expected, $page->locator('.tox-dialog input')->first()->inputValue());
        $this->assertTrue($page->evaluate('() => document.activeElement.matches(".tox-dialog input")'));
    }

    public static function provideImageSources(): iterable
    {
        yield 'managed file' => [self::DUMMY_IMAGE, '{{file::%uuid%|urlattr}}'];
        yield 'managed file with a space' => ['files/images/picker image.jpg', '{{file::%uuid%|urlattr}}'];
        yield 'legacy image' => [self::DUMMY_IMAGE, '{{env::base_path}}/'.self::DUMMY_IMAGE];
    }

    public function testInlineEditorInsertsAPickedLink(): void
    {
        $fixtures = self::managedEdition()->database()->fixtures();

        $backend = $this->login(path: $fixtures->interpolate('/contao?do=article&table=tl_content&act=edit&id={content_list}'));

        $page = $backend->page();
        $page->locator('#pal_list_legend [data-contao--inline-rte-target="editor"]')->first()->click();
        $page->locator('button[data-mce-name="link"]')->first()->click();
        $page->locator('.tox-browse-url')->click();

        $frame = $page->frameLocator('.modal iframe');
        $frame->locator('#tl_listing input[value*="link_url::"]')->first()->click();

        $page->locator('.modal-footer .primary')->click();
        $page->locator('.modal')->waitFor(['state' => 'detached']);

        $this->assertStringContainsString('{{link_url::', $page->locator('.tox-dialog input')->first()->inputValue());
    }

    public function testSameOriginLinkKeepsItsDomainOnAnotherWebsite(): void
    {
        $id = $this->createTextElement('<p>Foobar</p>');

        $backend = $this->login(path: '/contao?do=article&table=tl_content&id='.$id.'&act=edit');
        $page = $backend->page();

        $request = Request::create($page->url());
        $url = $request->getSchemeAndHttpHost().'/foobar';

        $database = self::managedEdition()->database();
        $connection = $database->connection();
        $root = $database->fixtures()->value('page_main_website', 'id');
        $microsite = $database->fixtures()->value('page_microsite', 'id');

        $connection->update('tl_page', ['dns' => $request->getHost(), 'fallback' => 1, 'useSSL' => (int) $request->isSecure()], ['id' => $root]);
        $connection->update('tl_page', ['dns' => 'microsite.example', 'useSSL' => (int) $request->isSecure()], ['id' => $microsite]);

        $page->waitForFunction('() => window.hugerte?.get("ctrl_text")?.initialized');
        $page->evaluate(
            <<<'JS'
                () => {
                    const editor = hugerte.get('ctrl_text');
                    editor.focus();
                    editor.selection.select(editor.getBody().querySelector('p'), true);
                    editor.execCommand('mceLink');
                }
                JS,
        );

        $input = $page->locator('.tox-dialog input')->first();
        $input->fill($url);
        $input->press('Enter');

        $page->waitForFunction('() => hugerte.get("ctrl_text").getBody().querySelector("a")');

        $this->assertStringContainsString('href="'.$url.'"', $page->evaluate('() => hugerte.get("ctrl_text").getContent()'));

        $backend->submitForm('Save');

        $text = $connection->fetchOne('SELECT text FROM tl_content WHERE id = ?', [$id]);
        $this->assertStringContainsString('href="{{link_root_base::'.$root.'}}/foobar"', $text);

        $origin = $request->getScheme().'://microsite.example:'.$request->getPort();

        $browser = self::managedEdition()->createHttpBrowser(HttpBrowserOptions::create()->withSimulatedOrigin($origin));
        $crawler = $browser->request('GET', '/microsite-home', server: ['HTTP_ACCEPT' => 'text/html']);

        $this->assertSame(200, $browser->getInternalResponse()->getStatusCode());
        $this->assertSame($url, $crawler->selectLink('Foobar')->attr('href'));
    }

    public function testDomainlessRootLinksFollowTheWebsiteToAnotherHost(): void
    {
        $database = self::managedEdition()->database();
        $connection = $database->connection();
        $root = $database->fixtures()->value('page_main_website', 'id');
        $connection->update('tl_page', ['language' => 'de', 'urlPrefix' => 'de', 'fallback' => 1], ['id' => $root]);

        $id = $this->createTextElement('<p>Text</p>');
        $backend = $this->login(path: '/contao?do=article&table=tl_content&id='.$id.'&act=edit');

        $page = $backend->page();
        $page->waitForFunction('() => window.hugerte?.get("ctrl_text")?.initialized');
        $page->evaluate(
            <<<'JS'
                () => hugerte.get('ctrl_text').setContent('<p><a href="/de/foo.html">Page</a> <a href="/files/doc.pdf">Download</a></p>')
                JS,
        );

        $backend->submitForm('Save');

        $text = $connection->fetchOne('SELECT text FROM tl_content WHERE id = ?', [$id]);
        $this->assertStringContainsString('href="{{link_root_prefix::'.$root.'}}/foo.html"', $text);
        $this->assertStringContainsString('href="{{link_root_base::'.$root.'}}/files/doc.pdf"', $text);

        $browser = self::managedEdition()->createHttpBrowser(HttpBrowserOptions::create()->withSimulatedOrigin('https://production.example'));
        $crawler = $browser->request('GET', '/microsite-home', server: ['HTTP_ACCEPT' => 'text/html']);

        $this->assertSame(200, $browser->getInternalResponse()->getStatusCode());
        $this->assertSame('https://production.example/de/foo.html', $crawler->selectLink('Page')->attr('href'));
        $this->assertSame('https://production.example/files/doc.pdf', $crawler->selectLink('Download')->attr('href'));
    }

    public function testStandaloneRootPrefixRedirectsToTheLanguageRoot(): void
    {
        $database = self::managedEdition()->database();
        $root = $database->fixtures()->value('page_main_website', 'id');

        $database->connection()->update(
            'tl_page',
            [
                'dns' => 'example.org',
                'useSSL' => 1,
                'language' => 'de',
                'urlPrefix' => 'de',
                'disableLanguageRedirect' => 1,
            ],
            ['id' => $root],
        );

        $this->createTextElement('<p><a href="{{link_root_prefix::'.$root.'}}">Home</a></p>');

        $browser = self::managedEdition()->createHttpBrowser(HttpBrowserOptions::create()->withSimulatedOrigin('https://localhost'));
        $crawler = $browser->request('GET', '/microsite-home', server: ['HTTP_ACCEPT' => 'text/html']);
        $url = $crawler->selectLink('Home')->attr('href');

        $this->assertSame('https://example.org/de', $url);

        $request = Request::create($url);

        $browser = self::managedEdition()->createHttpBrowser(HttpBrowserOptions::create()->withSimulatedOrigin($request->getSchemeAndHttpHost()));
        $browser->request('GET', $request->getPathInfo(), server: ['HTTP_ACCEPT' => 'text/html']);

        $response = $browser->getInternalResponse();

        $this->assertSame(301, $response->getStatusCode());
        $this->assertSame($url.'/', $response->getHeader('Location'));
    }

    public function testEditingSharedContentKeepsTheOriginalWebsiteAndLegacyImage(): void
    {
        $database = self::managedEdition()->database();
        $connection = $database->connection();
        $root = $database->fixtures()->value('page_main_website', 'id');
        $connection->update('tl_page', ['dns' => 'example.org', 'fallback' => 1, 'useSSL' => 1, 'disableLanguageRedirect' => 1], ['id' => $root]);

        $id = $this->createTextElement('<p><a href="{{link_root_prefix::'.$root.'}}/news?a=1&b=2">News</a><img src="{{env::base_path}}/preview.jpg?a=1&b=2" alt="Preview"></p>');
        $backend = $this->login(path: '/contao?do=article&table=tl_content&id='.$id.'&act=edit');

        $page = $backend->page();
        $page->waitForFunction('() => window.hugerte?.get("ctrl_text")?.getBody()?.querySelector("img")?.naturalWidth > 0');

        $this->assertSame('https://example.org/news?a=1&b=2', $page->evaluate('() => hugerte.get("ctrl_text").getBody().querySelector("a").href'));

        $page->evaluate(
            <<<'JS'
                () => {
                    const editor = hugerte.get('ctrl_text');
                    editor.selection.select(editor.getBody(), true);
                    editor.selection.collapse(false);
                    editor.insertContent('<p><a href="https://example.org/contact">Contact</a> <a href="https://example.org/files/doc.pdf">Download</a></p>');
                }
                JS,
        );

        $backend->submitForm('Save');

        $text = $connection->fetchOne('SELECT text FROM tl_content WHERE id = ?', [$id]);
        $this->assertStringContainsString('href="{{link_root_base::'.$root.'}}/contact"', $text);
        $this->assertStringContainsString('href="{{link_root_prefix::'.$root.'}}/news?a=1&b=2">News</a>', $text);
        $this->assertStringContainsString('href="{{link_root_base::'.$root.'}}/files/doc.pdf"', $text);
        $this->assertStringContainsString('src="{{env::base_path}}/preview.jpg?a=1&b=2"', $text);

        $connection->update('tl_page', ['dns' => 'new.example.org', 'urlPrefix' => 'de'], ['id' => $root]);

        $browser = self::managedEdition()->createHttpBrowser(HttpBrowserOptions::create()->withSimulatedOrigin('https://localhost'));
        $browser->setServerParameter('HTTP_ACCEPT', 'text/html');

        $crawler = $browser->request('GET', '/microsite-home');

        $this->assertSame(200, $browser->getInternalResponse()->getStatusCode());
        $this->assertSame('https://new.example.org/files/doc.pdf', $crawler->selectLink('Download')->attr('href'));
        $this->assertSame('https://new.example.org/de/news?a=1&b=2', $crawler->selectLink('News')->attr('href'));
        $this->assertSame('https://new.example.org/contact', $crawler->selectLink('Contact')->attr('href'));
    }

    public function testEditingTextPreservesLegacyLinksAndImagePreviews(): void
    {
        $id = $this->createTextElement('<p>Text <a href="{{env::base_path}}/foo">Contao</a><img src="{{env::base_path}}/preview.jpg" alt="Preview"></p>');

        $backend = $this->login(path: '/contao?do=article&table=tl_content&id='.$id.'&act=edit');
        $page = $backend->page();

        $previewLoaded = '() => window.hugerte?.get("ctrl_text")?.getBody()?.querySelector("img")?.naturalWidth > 0';

        $page->waitForFunction($previewLoaded);

        $page->evaluate('() => hugerte.get("ctrl_text").focus()');
        $page->keyboard()->press('Control+Home');
        $page->keyboard()->type('Edited ');

        $backend->submitForm('Save');
        $page->waitForFunction($previewLoaded);

        $text = self::managedEdition()->database()->connection()->fetchOne('SELECT text FROM tl_content WHERE id = ?', [$id]);

        $this->assertStringContainsString('Edited Text', $text);
        $this->assertStringContainsString('href="{{env::base_path}}/foo">Contao</a>', $text);
        $this->assertStringContainsString('src="{{env::base_path}}/preview.jpg"', $text);
    }

    protected static function createApplicationConfig(): ManagedEditionConfig
    {
        return self::createBackendApplicationConfig()->withSimulatedOrigins();
    }

    private function createTextElement(string $text): int
    {
        $database = self::managedEdition()->database();

        $connection = $database->connection();
        $connection->insert('tl_content', [
            'pid' => $database->fixtures()->value('article_microsite_home', 'id'),
            'ptable' => 'tl_article',
            'type' => 'text',
            'tstamp' => time(),
            'text' => $text,
        ]);

        return (int) $connection->lastInsertId();
    }
}
