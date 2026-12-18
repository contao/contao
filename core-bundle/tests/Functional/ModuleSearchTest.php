<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Functional;

use Contao\ModuleModel;
use Contao\ModuleSearch;
use Contao\Search;
use Contao\System;
use Contao\TestCase\FunctionalTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;

class ModuleSearchTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $GLOBALS['TL_LANGUAGE'] = 'en';

        System::setContainer(static::getContainer());
        System::loadLanguageFile('default', 'en', true);

        static::loadFixtures([__DIR__.'/../Fixtures/Functional/Search/search-module.yaml']);

        $this->indexPage('csharp', 'C# developer');
        $this->indexPage('phrase', 'foo bar baz');
        $this->indexPage('reversed', 'bar foo');
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TL_LANGUAGE'], $GLOBALS['TL_LANG']);

        parent::tearDown();
    }

    public function testFindsPhrase(): void
    {
        $crawler = $this->search('"foo bar"');

        $this->assertSame(['https://contao.wip/phrase'], $crawler->filterXPath('//h3/a')->each(static fn (Crawler $link) => $link->attr('href')));
    }

    public function testFindsKeywordWithHashSign(): void
    {
        $crawler = $this->search('C#');

        $this->assertSame(['https://contao.wip/csharp'], $crawler->filterXPath('//h3/a')->each(static fn (Crawler $link) => $link->attr('href')));
    }

    public function testShowsKeywordInSearchField(): void
    {
        $crawler = $this->search('"foo bar" C#');

        $this->assertSame('"foo bar" C#', $crawler->filterXPath('//input[@name="keywords"]')->attr('value'));
    }

    public function testEncodesKeywordInHeader(): void
    {
        $html = $this->generate('<b>{{date}}</b>');

        $this->assertStringContainsString('<strong>&lt;b&gt;&#123;&#123;date&#125;&#125;&lt;/b&gt;</strong>', $html);
    }

    private function search(string $keywords): Crawler
    {
        return new Crawler($this->generate($keywords));
    }

    private function generate(string $keywords): string
    {
        static::getContainer()->get('request_stack')->push(new Request(['keywords' => $keywords]));

        $module = new ModuleSearch(ModuleModel::findById(1));

        return $module->generate();
    }

    private function indexPage(string $url, string $content): void
    {
        Search::indexPage([
            'url' => "https://contao.wip/$url",
            'content' => '<head><meta name="description" content=""><meta name="keywords" content=""></head><body>'.$content,
            'protected' => false,
            'groups' => '',
            'pid' => '1',
            'title' => $url,
            'language' => 'en',
            'meta' => [],
        ]);
    }
}
