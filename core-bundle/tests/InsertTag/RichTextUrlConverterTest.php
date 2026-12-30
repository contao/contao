<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\InsertTag;

use Contao\CoreBundle\InsertTag\OutputType;
use Contao\CoreBundle\InsertTag\ResolvedInsertTag;
use Contao\CoreBundle\InsertTag\ResolvedParameters;
use Contao\CoreBundle\InsertTag\Resolver\LinkRootPrefixInsertTag;
use Contao\CoreBundle\InsertTag\RichTextUrlConverter;
use Contao\CoreBundle\Routing\ContentUrlGenerator;
use Contao\CoreBundle\Routing\Page\PageRegistry;
use Contao\CoreBundle\Routing\PageUrlGenerator;
use Contao\CoreBundle\Tests\TestCase;
use Contao\FilesModel;
use Contao\PageModel;
use Contao\StringUtil;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Cmf\Component\Routing\RouteProviderInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\RequestContext;

class RichTextUrlConverterTest extends TestCase
{
    private int $publishedRootLookups = 0;
    private int $pageLookups = 0;
    private ContentUrlGenerator $urlGenerator;
    private TestHandler $logs;
    private RequestContext $context;
    private RequestStack $requestStack;
    private LinkRootPrefixInsertTag $resolver;
    private RichTextUrlConverter $converter;

    protected function setUp(): void
    {
        parent::setUp();

        $request = Request::create('https://example.org/cms/contao', server: ['SCRIPT_NAME' => '/cms/index.php', 'SCRIPT_FILENAME' => '/cms/index.php']);

        $this->requestStack = new RequestStack();
        $this->requestStack->push($request);

        $roots = [];

        $websites = [
            1 => ['example.org', '', true],
            2 => ['example.org', 'en', false],
            3 => ['other.org', 'de', true],
            4 => ['example.org', 'fr', false],
            5 => ['example.org', 'fr', false],
            6 => ['', 'it', true],
            7 => ['unpublished.org', '', true],
            8 => ['other.org', 'fr', false],
            9 => ['no-fallback.org', 'es', false],
            10 => ['ambiguous.org', 'nl', true],
            11 => ['ambiguous.org', 'it', true],
            12 => ['', 'de', false],
            13 => ['', 'en', false],
        ];

        foreach ($websites as $id => [$dns, $prefix, $fallback]) {
            $roots[$id] = $this->createClassWithPropertiesStub(PageModel::class, [
                'id' => $id,
                'type' => 'root',
                'published' => 7 !== $id,
                'fallback' => $fallback,
                'alias' => 'website',
                'dns' => $dns,
                'domain' => $dns,
                'urlPrefix' => $prefix,
                'urlSuffix' => '.html',
                'rootUseSSL' => true,
                'requireItem' => false,
                'rootLanguage' => 'en',
            ]);
        }

        $file = $this->createClassWithPropertiesStub(FilesModel::class, ['uuid', 'path']);
        $file->path = 'files/test.jpg';
        $file->uuid = StringUtil::uuidToBin('9e474bae-ce18-11ec-9465-cadae3e5cf5d');

        $specialFile = $this->createClassWithPropertiesStub(FilesModel::class, ['uuid', 'path']);
        $specialFile->path = 'files/my folder/photo #1.jpg';
        $specialFile->uuid = StringUtil::uuidToBin('9e474bae-ce18-11ec-9465-cadae3e5cf5e');

        $files = $this->createAdapterStub(['findByPath', 'findByUuid']);
        $files
            ->method('findByUuid')
            ->willReturnMap([['9e474bae-ce18-11ec-9465-cadae3e5cf5d', $file], ['9e474bae-ce18-11ec-9465-cadae3e5cf5e', $specialFile]])
        ;
        $files
            ->method('findByPath')
            ->willReturnMap([['files/test.jpg', $file], [$specialFile->path, $specialFile]])
        ;

        $pages = $this->createAdapterStub(['findPublishedRootPages', 'findById']);
        $pages
            ->method('findPublishedRootPages')
            ->willReturnCallback(
                function () use ($roots): array {
                    ++$this->publishedRootLookups;

                    return array_filter($roots, static fn (PageModel $root) => $root->published);
                },
            )
        ;
        $pages
            ->method('findById')
            ->willReturnCallback(
                function (int $id) use ($roots): PageModel|null {
                    ++$this->pageLookups;

                    return $roots[$id] ?? null;
                },
            )
        ;

        $framework = $this->createContaoFrameworkStub([
            PageModel::class => $pages,
            FilesModel::class => $files,
        ]);

        $this->context = new RequestContext()->fromRequest($request);
        $registry = new PageRegistry($this->createStub(Connection::class));

        $generator = new PageUrlGenerator($this->createStub(RouteProviderInterface::class), $registry);
        $generator->setContext($this->context);

        $this->logs = new TestHandler();

        $this->urlGenerator = new ContentUrlGenerator($generator, $registry, $this->createStub(EntityManagerInterface::class), $framework, []);
        $this->resolver = new LinkRootPrefixInsertTag($this->urlGenerator, new Logger('contao.error', [$this->logs]));
        $this->converter = new RichTextUrlConverter($this->urlGenerator, $framework, $this->requestStack);
    }

    public function testAlwaysGeneratesAbsoluteUrls(): void
    {
        $result = ($this->resolver)(new ResolvedInsertTag('link_root_prefix', new ResolvedParameters(['2']), []));

        $this->assertSame('https://example.org/cms/en', $result->getValue());
        $this->assertSame(OutputType::url, $result->getOutputType());
        $this->assertSame(['contao.db.tl_page.2'], $result->getCacheTags());
    }

    public function testReusesPublishedRootsUntilResetWithoutIndividualLookups(): void
    {
        $html = '<a href="https://other.org/cms/de/news">News</a>';
        $stored = '<a href="{{link_root_prefix::3}}/news">News</a>';

        $this->assertSame($stored, $this->converter->toStorage($html));
        $this->assertSame($html, $this->converter->toEditor($stored));
        $this->assertSame($stored, $this->converter->toStorage($html));
        $this->assertSame('https://other.org/cms/de/', $this->urlGenerator->generateRootUrl(3));
        $this->assertSame(1, $this->publishedRootLookups);
        $this->assertSame(0, $this->pageLookups);

        $this->converter->reset();
        $this->urlGenerator->reset();

        $this->assertSame($html, $this->converter->toEditor($stored));
        $this->assertSame($html, $this->converter->toEditor($stored));
        $this->assertSame($stored, $this->converter->toStorage($html));
        $this->assertSame(2, $this->publishedRootLookups);
        $this->assertSame(1, $this->pageLookups);
    }

    public function testSharedContentKeepsItsOriginalDomain(): void
    {
        $stored = $this->converter->toStorage('<a href="https://example.org/cms/foobar">Link</a>');
        $this->assertSame('<a href="{{link_root_base::1}}/foobar">Link</a>', $stored);

        $this->context->setHost('other.org');
        $this->urlGenerator->reset();

        $result = ($this->resolver)(new ResolvedInsertTag('link_root_base', new ResolvedParameters(['1']), []));
        $this->assertSame('https://example.org/cms/foobar', $result->getValue().'/foobar');
    }

    public function testUnprefixedUrlsUseTheFallbackRootWithoutItsLanguagePrefix(): void
    {
        $html = '<a href="https://other.org/cms/files/doc.pdf"><img src="https://other.org/cms/files/img.jpg?v=1#preview"></a><a href="https://other.org/cms/fr/news">News</a>';
        $stored = '<a href="{{link_root_base::3}}/files/doc.pdf"><img src="{{link_root_base::3}}/files/img.jpg?v=1#preview"></a><a href="{{link_root_prefix::8}}/news">News</a>';

        $this->assertSame($stored, $this->converter->toStorage($html));
        $this->assertSame($html, $this->converter->toEditor($stored));

        $result = ($this->resolver)(new ResolvedInsertTag('link_root_base', new ResolvedParameters(['3']), []));
        $this->assertSame('https://other.org/cms', $result->getValue());
        $this->assertSame(['contao.db.tl_page.3'], $result->getCacheTags());
        $this->assertSame(0, $this->pageLookups);
        $this->assertSame(1, $this->publishedRootLookups);
    }

    public function testUnprefixedUrlsRequireAnUnambiguousFallbackRoot(): void
    {
        $html = '<img src="https://no-fallback.org/cms/files/img.jpg"><img src="https://ambiguous.org/cms/files/img.jpg">';
        $this->assertSame($html, $this->converter->toStorage($html));
    }

    #[DataProvider('provideRootTags')]
    public function testMissingRootLogsAnErrorAndKeepsTheLinkOffTheCurrentSite(string $tag): void
    {
        $result = ($this->resolver)(new ResolvedInsertTag($tag, new ResolvedParameters(['99']), []));
        $original = '<a href="{{'.$tag.'::99}}/news">News</a>';

        $this->assertTrue($this->logs->hasErrorThatContains('{{'.$tag.'::99}}'));
        $this->assertSame('https://missing-root.invalid/news', $result->getValue().'/news');
        $this->assertSame(OutputType::url, $result->getOutputType());
        $this->assertSame(['contao.db.tl_page.99'], $result->getCacheTags());
        $this->assertSame($original, $this->converter->toEditor($original));
        $this->assertSame($original, $this->converter->toStorage('<a href="{{'.$tag.'::99|urlattr}}/news">News</a>', $original));
    }

    public static function provideRootTags(): iterable
    {
        yield ['link_root_prefix'];
        yield ['link_root_base'];
    }

    public function testDomainlessRootUsesTheCurrentOriginAndItsOwnPrefix(): void
    {
        $tag = new ResolvedInsertTag('link_root_prefix', new ResolvedParameters(['6']), []);
        $original = '<a href="{{link_root_prefix::6}}/news">News</a>';
        $preview = '<a href="https://example.org/cms/it/news">News</a>';

        $this->assertSame($preview, $this->converter->toEditor($original));
        $this->assertSame($original, $this->converter->toStorage($preview, $original));
        $this->assertSame($original, $this->converter->toStorage($preview));

        $this->context->setHost('other.org');
        $this->context->setScheme('http');
        $this->context->setHttpPort(8080);

        $this->assertSame('http://other.org:8080/cms/it', ($this->resolver)($tag)->getValue());
        $this->assertSame([], $this->logs->getRecords());
    }

    public function testUnpublishedRootStillResolvesWithoutMatchingNewLinks(): void
    {
        $result = ($this->resolver)(new ResolvedInsertTag('link_root_prefix', new ResolvedParameters(['7']), []));
        $html = '<a href="https://unpublished.org/cms/news">News</a>';

        $this->assertSame('https://unpublished.org/cms', $result->getValue());
        $this->assertSame($html, $this->converter->toEditor('<a href="{{link_root_prefix::7}}/news">News</a>'));
        $this->assertSame($html, $this->converter->toStorage($html));
        $this->assertSame('<a href="{{link_root_prefix::7}}/news">News</a>', $this->converter->toStorage($html, '<a href="{{link_root_prefix::7}}/news">News</a>'));
    }

    public function testOnlyMatchesNewAndChangedUrlsToTheMostSpecificRoot(): void
    {
        $original = '<a href="{{link_root_prefix::1}}/en/news">News</a><img src="{{link_root_prefix::1}}/en/logo.svg">';
        $edited = str_replace('News', 'Updates', $this->converter->toEditor($original));

        $this->assertSame(
            '<a href="{{link_root_prefix::1}}/en/news">Updates</a><img src="{{link_root_prefix::1}}/en/logo.svg"><a href="{{link_root_prefix::2}}/news">New</a>',
            $this->converter->toStorage($edited.'<a href="https://example.org/cms/en/news">New</a>', $original),
        );

        $this->assertSame(
            '<a href="{{link_root_prefix::2}}/events">Updates</a><img src="{{link_root_prefix::1}}/en/logo.svg">',
            $this->converter->toStorage(str_replace('/news', '/events', $edited), $original),
        );
    }

    public function testDomainlessRootsKeepLinksPortableWhenMovingTheWebsite(): void
    {
        $request = Request::create('https://my-website.wip/cms/contao', server: ['SCRIPT_NAME' => '/cms/index.php', 'SCRIPT_FILENAME' => '/cms/index.php']);
        $this->requestStack->push($request);
        $this->context->fromRequest($request);

        $html = '<a href="/cms/de/foo.html">Page</a><img src="/cms/files/img.jpg">';
        $stored = '<a href="{{link_root_prefix::12}}/foo.html">Page</a><img src="{{link_root_base::6}}/files/img.jpg">';

        $this->assertSame($stored, $this->converter->toStorage($html));
        $this->assertSame($stored, $this->converter->toStorage($this->converter->toEditor($html)));
        $this->assertSame(1, $this->publishedRootLookups);
        $this->assertSame(0, $this->pageLookups);

        $this->context->setHost('production.org');
        $this->context->setBaseUrl('');

        $this->assertSame('<a href="https://production.org/de/foo.html">Page</a><img src="https://production.org/files/img.jpg">', $this->converter->toEditor($stored));
    }

    public function testConfiguredDomainWinsWhenDomainlessRootsMatchTheSameUrls(): void
    {
        $this->assertSame(
            '<a href="{{link_root_prefix::2}}/news">News</a><a href="{{link_root_base::1}}/about">About</a>',
            $this->converter->toStorage('<a href="/cms/en/news">News</a><a href="/cms/about">About</a>'),
        );
    }

    #[DataProvider('provideLinkAndImageUrls')]
    public function testConvertsLinkAndImageUrlsForEditingAndStorage(string $input, string $editor, string $stored): void
    {
        $this->assertSame($editor, $this->converter->toEditor($input));
        $this->assertSame($stored, $this->converter->toStorage($editor, $input));
        $this->assertSame($stored, $this->converter->toStorage($stored, $stored));
    }

    public static function provideLinkAndImageUrls(): iterable
    {
        $file = '<img src="{{file::9e474bae-ce18-11ec-9465-cadae3e5cf5e|urlattr}}">';
        yield 'managed file with spaces and a hash' => [$file, '<img src="files/my%20folder/photo%20%231.jpg">', $file];

        yield 'language root without trailing slash' => [
            '<a href="https://other.org/cms/de?ref=1">Home</a>',
            '<a href="https://other.org/cms/de?ref=1">Home</a>',
            '<a href="{{link_root_prefix::3}}?ref=1">Home</a>',
        ];

        yield 'base with URL attribute flag' => [
            '<img src="{{link_root_base::3|urlattr}}/files/logo.svg">',
            '<img src="https://other.org/cms/files/logo.svg">',
            '<img src="{{link_root_base::3|urlattr}}/files/logo.svg">',
        ];

        yield 'root with URL attribute flag' => [
            '<img src="{{link_root_prefix::2|urlattr}}/logo.svg">',
            '<img src="https://example.org/cms/en/logo.svg">',
            '<img src="{{link_root_prefix::2|urlattr}}/logo.svg">',
        ];

        $images = '<img src="{{link_root_prefix::1}}/files/logo.svg" alt="A"><img src="{{env::base_path}}/files/logo.svg" alt="B">';
        yield 'absolute root and relative legacy image previews' => [
            $images,
            '<img src="https://example.org/cms/files/logo.svg" alt="A"><img src="files/logo.svg" alt="B">',
            $images,
        ];

        $images = '<img src="{{file::9e474bae-ce18-11ec-9465-cadae3e5cf5d|urlattr}}" alt="A"><img src="{{env::base_path}}/files/test.jpg" alt="B">';
        yield 'identical previews for managed and legacy images' => [
            $images,
            '<img src="files/test.jpg" alt="A"><img src="files/test.jpg" alt="B">',
            $images,
        ];

        yield 'relative link with trailing slash' => [
            '<a href="en/foo/">Foo</a>',
            '<a href="https://example.org/cms/en/foo/">Foo</a>',
            '<a href="{{link_root_prefix::2}}/foo/">Foo</a>',
        ];

        yield 'trailing slash before query and fragment' => [
            '<a href="en/foo/?page=2#top">Foo</a>',
            '<a href="https://example.org/cms/en/foo/?page=2#top">Foo</a>',
            '<a href="{{link_root_prefix::2}}/foo/?page=2#top">Foo</a>',
        ];

        yield 'scheme-relative link to a configured website' => [
            '<a href="//example.org/cms/en/foo">Foo</a>',
            '<a href="https://example.org/cms/en/foo">Foo</a>',
            '<a href="{{link_root_prefix::2}}/foo">Foo</a>',
        ];

        $absolute = '<a href="https://{{env::host}}/foo">Foo</a>';
        yield 'scheme-relative link with a dynamic hostname' => [
            '<a href="//{{env::host}}/foo">Foo</a>',
            $absolute,
            $absolute,
        ];

        yield 'relative link resolving to the domain root' => [
            '<a href="../">Home</a>',
            '<a href="https://example.org/">Home</a>',
            '<a href="https://example.org/">Home</a>',
        ];

        yield 'relative link and unmanaged image' => [
            '<p><a href="en/foo.html"><img src="files/img.jpg" alt></a></p>',
            '<p><a href="https://example.org/cms/en/foo.html"><img src="https://example.org/cms/files/img.jpg" alt=""></a></p>',
            '<p><a href="{{link_root_prefix::2}}/foo.html"><img src="{{link_root_base::1}}/files/img.jpg" alt=""></a></p>',
        ];

        $html = '<p><a href="#top"><img src="data:img" alt></a></p>';
        yield 'fragment and data URI' => [$html, $html, $html];

        $absolute = '<p><a href="https://example.org/en/foo.html"><img src="https://localhost/files/img.jpg" alt=""></a></p>';
        yield 'path outside the installation and external image' => [
            '<p><a href="/en/foo.html"><img src="https://localhost/files/img.jpg" alt></a></p>',
            $absolute,
            $absolute,
        ];

        yield 'legacy base path on both attributes' => [
            '<p><a href="{{env::base_path}}/en/foo.html"><img src="{{env::base_path}}/files/img.jpg" alt></a></p>',
            '<p><a href="{{env::base_path}}/en/foo.html"><img src="files/img.jpg" alt=""></a></p>',
            '<p><a href="{{env::base_path}}/en/foo.html"><img src="{{env::base_path}}/files/img.jpg" alt=""></a></p>',
        ];

        $absolute = '<p><a href="https://example.org/en/foo.html"><img src="data:img" alt=""></a></p>';
        yield 'path outside the installation and data URI' => [
            '<p><a href="/en/foo.html"><img src="data:img" alt></a></p>',
            $absolute,
            $absolute,
        ];

        $html = '<p><a href="{{env::path}}/en/foo.html"><img src="https://localhost/files/img.jpg" alt></a></p>';
        yield 'other environment tag and external image' => [$html, $html, $html];

        yield 'file UUID without a flag surrounded by text' => [
            'Foo <img src="{{file::9e474bae-ce18-11ec-9465-cadae3e5cf5d}}" /> Bar',
            'Foo <img src="files/test.jpg"> Bar',
            'Foo <img src="{{file::9e474bae-ce18-11ec-9465-cadae3e5cf5d|urlattr}}"> Bar',
        ];

        $html = 'Foo <img src="{{file::##simple-token##|urlattr}}" /> Bar';
        yield 'unresolved file token surrounded by text' => [$html, $html, $html];
    }

    public function testRoundTrip(): void
    {
        $html = '<p><a href="https://example.org/cms/en/news?a=1&amp;b=2#top">News</a> <a href="https://other.org/cms/de/">DE</a><img src="https://example.org/cms/english/logo.svg"></p>';
        $stored = '<p><a href="{{link_root_prefix::2}}/news?a=1&amp;b=2#top">News</a> <a href="{{link_root_prefix::3}}/">DE</a><img src="{{link_root_base::1}}/english/logo.svg"></p>';

        $this->assertSame($stored, $this->converter->toStorage($html));
        $this->assertSame($html, $this->converter->toEditor($stored));
        $this->assertSame($stored, $this->converter->toStorage($stored));
    }

    public function testKeepsOriginalReferencesWhenTheEditorEscapesQueryStrings(): void
    {
        $original = '<a href="{{link_root_prefix::1}}/en/page?x=1&y=2"><img src="{{env::base_path}}/en/logo.svg?x=1&#38;y=2"></a>';
        $edited = '<a href="https://example.org/cms/en/page?x=1&amp;y=2"><img src="en/logo.svg?x=1&amp;y=2"></a>';

        $this->assertSame($original, $this->converter->toStorage($edited, $original));

        $this->assertSame(
            '<a href="{{link_root_prefix::2}}/page?x=1&amp;y=3"><img src="{{link_root_prefix::2}}/logo.svg?x=1&amp;y=3"></a>',
            $this->converter->toStorage(str_replace('y=2', 'y=3', $edited), $original),
        );
    }

    public function testResolvesRelativeLinksWithApostrophesAndSpaces(): void
    {
        $input = '<a href="en/John\'s page?q=two words">Search</a>';
        $stored = '<a href="{{link_root_prefix::2}}/John\'s%20page?q=two%20words">Search</a>';
        $absolute = '<a href="https://example.org/cms/en/John\'s%20page?q=two%20words">Search</a>';

        $this->assertSame($stored, $this->converter->toStorage($input));
        $this->assertSame($absolute, $this->converter->toEditor($input));
        $this->assertSame($absolute, $this->converter->toEditor($stored));
    }

    public function testResolvesRelativeLinksWithoutEncodingEmbeddedInsertTags(): void
    {
        foreach (['news?lang={{page::language|urlattr}}', 'news/{{page::id}}/details', 'news#{{page::alias}}', 'news/#{{page::alias}}', 'news/?lang={{page::language}}'] as $path) {
            $input = '<a href="en/'.$path.'">News</a>';
            $absolute = '<a href="https://example.org/cms/en/'.$path.'">News</a>';
            $stored = '<a href="{{link_root_prefix::2}}/'.$path.'">News</a>';

            $this->assertSame($stored, $this->converter->toStorage($input));
            $this->assertSame($absolute, $this->converter->toEditor($input));
            $this->assertSame($absolute, $this->converter->toEditor($stored));
        }

        $original = '<a href="{{link_root_prefix::1}}/en/news?lang={{page::language}}">News</a>';
        $validated = '<a href="https://example.org/cms/en/news?lang={{page::language|urlattr}}">News</a>';

        $this->assertSame($original, $this->converter->toStorage($validated, $original));
    }

    public function testLeavesUnrelatedAndAmbiguousLinksAlone(): void
    {
        foreach (['https://external.org/cms/', 'https://example.org/cms/fr/page', 'https://example.org/outside', 'mailto:info@example.org', '#top', 'data:image/png;base64,abc', '{{link_url::42}}', '{{link_root_prefix::99}}/missing'] as $url) {
            $html = '<a data-href="https://example.org/cms/" href="'.$url.'">Link</a>';

            $this->assertSame($html, $this->converter->toStorage($html));
            $this->assertSame($html, $this->converter->toEditor($html));
        }
    }

    public function testOnlyConvertsUrlAttributes(): void
    {
        $markup = '<!-- <a href="en/skip"> --><script>const text = \'<a href="en/skip">\'</script>';
        $html = $markup.'<a title=\'href="en/skip"\' HREF = \'en/news\'>News</a><img src="/cms/en/logo.svg">';
        $stored = $markup.'<a title="href=&quot;en/skip&quot;" href="{{link_root_prefix::2}}/news">News</a><img src="{{link_root_prefix::2}}/logo.svg">';

        $this->assertSame($stored, $this->converter->toStorage($html));
        $this->assertSame('<img src="https://example.org/cms/files/test.jpg">', $this->converter->toEditor('<img src="files/test.jpg">'));
    }

    public function testKeepsEncodedInsertTagsInactive(): void
    {
        $text = '<p>&#123;&#123;link_url::42&#125;&#125; &amp; &copy;</p>';

        $this->assertSame(
            $text.'<a href="{{link_root_prefix::2}}/news">News</a>',
            $this->converter->toStorage($text.'<a href=en/news>News</a>'),
        );

        $path = 'news?x=1&#38;y=&#123;&#123;page::id&#125;&#125;#top';

        $this->assertSame(
            '<a href="{{link_root_prefix::2}}/'.$path.'">News</a>',
            $this->converter->toStorage('<a href="en/'.$path.'">News</a>'),
        );

        $original = '<a href="{{link_root_prefix::2}}/news?q={{page::id|urlattr}}">News</a>';
        $escaped = 'news?q=&#123;&#123;page::id|urlattr&#125;&#125;';

        $this->assertSame(
            '<a href="{{link_root_prefix::2}}/'.$escaped.'">News</a>',
            $this->converter->toStorage('<a href="https://example.org/cms/en/'.$escaped.'">News</a>', $original),
        );
    }

    public function testKeepsLegacyLinksAndImagesWhenEditingSharedContent(): void
    {
        $legacy = '<a href="{{env::base_path}}/en/page"><img src="{{env::base_path}}/files/test.jpg"></a>';
        $preview = '<a href="{{env::base_path}}/en/page"><img src="files/test.jpg"></a>';
        $this->assertSame($preview, $this->converter->toEditor($legacy));

        $validated = str_replace('base_path}}', 'base_path|urlattr}}', $preview);
        $flagged = str_replace('base_path}}', 'base_path|urlattr}}', $legacy);

        $this->assertSame($validated, $this->converter->toEditor($flagged));
        $this->assertSame($legacy, $this->converter->toStorage($validated, $legacy));
        $this->assertSame($flagged, $this->converter->toStorage($validated, $flagged));

        $this->assertSame(
            $legacy.'<a href="{{link_root_prefix::2}}/page">New</a>',
            $this->converter->toStorage($validated.'<a href="https://example.org/cms/en/page">New</a>', $legacy),
        );
    }

    public function testKeepsFileReferencesWithALegacyBasePath(): void
    {
        $file = '{{file::9e474bae-ce18-11ec-9465-cadae3e5cf5d|urlattr}}';
        $url = '{{env::base_path}}/'.$file;
        $original = '<a href="'.$url.'"><img src="'.$url.'"></a>';
        $preview = '<a href="'.$url.'"><img src="files/test.jpg"></a>';
        $validated = str_replace('base_path}}', 'base_path|urlattr}}', $preview);

        $this->assertSame($preview, $this->converter->toEditor($original));
        $this->assertSame($original, $this->converter->toStorage($validated, $original));

        $unflagged = str_replace('|urlattr', '', $original);
        $this->assertSame($unflagged, $this->converter->toStorage($validated, $unflagged));
    }

    public function testOnlyRestoresOriginalImageOccurrences(): void
    {
        $legacy = '<img src="{{env::base_path}}/en/logo.svg">';
        $preview = '<img src="en/logo.svg">';

        $this->assertSame(
            $legacy.'<img src="{{link_root_prefix::2}}/logo.svg">',
            $this->converter->toStorage($preview.$preview, $legacy),
        );

        $this->assertSame(
            '<img src="{{link_root_prefix::2}}/new.svg">',
            $this->converter->toStorage('<img src="https://example.org/cms/en/new.svg">', $legacy),
        );
    }

    public function testConvertsRelativeLinksAndFileAndRootTagsTogether(): void
    {
        $this->assertSame(
            '<a href="https://example.org/cms/relative.html"><img src="files/test.jpg"></a><a href="https://example.org/cms/en/page">Page</a>',
            $this->converter->toEditor('<a href="relative.html"><img src="{{file::9e474bae-ce18-11ec-9465-cadae3e5cf5d|urlattr}}"></a><a href="{{link_root_prefix::2}}/page">Page</a>'),
        );
    }

    public function testPreservesManagedFiles(): void
    {
        $tag = '{{file::9e474bae-ce18-11ec-9465-cadae3e5cf5d|urlattr}}';
        $stored = '<a href="'.$tag.'"><img src="'.$tag.'"></a>';
        $preview = '<a href="files/test.jpg"><img src="files/test.jpg"></a>';
        $absolute = '<a href="https://example.org/cms/files/test.jpg"><img src="https://example.org/cms/files/test.jpg"></a>';

        $this->assertSame($preview, $this->converter->toEditor($stored));
        $this->assertSame($stored, $this->converter->toStorage($preview, $stored));
        $this->assertSame($stored, $this->converter->toStorage($absolute));
        $this->assertSame('<img src="https://cdn.example.org/files/test.jpg">', $this->converter->toEditor('<img src="https://cdn.example.org/'.$tag.'">'));
    }
}
