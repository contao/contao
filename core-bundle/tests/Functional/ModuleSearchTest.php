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
        System::loadLanguageFile('default');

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

        $this->assertSame(['https://contao.wip/phrase'], $crawler->filter('h3 a')->each(static fn (Crawler $link) => $link->attr('href')));
    }

    public function testFindsKeywordWithHashSign(): void
    {
        $crawler = $this->search('C#');

        $this->assertSame(['https://contao.wip/csharp'], $crawler->filter('h3 a')->each(static fn (Crawler $link) => $link->attr('href')));
    }

    public function testShowsKeywordInSearchField(): void
    {
        $crawler = $this->search('"foo bar" C#');

        $this->assertSame('"foo bar" C#', $crawler->filter('input[name="keywords"]')->attr('value'));
    }

    private function search(string $keywords): Crawler
    {
        static::getContainer()->get('request_stack')->push(new Request(['keywords' => $keywords]));

        $module = new ModuleSearch(ModuleModel::findById(1));

        return new Crawler($module->generate());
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
