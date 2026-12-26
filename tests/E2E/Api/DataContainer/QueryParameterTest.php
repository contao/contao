<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\E2eTests\Api\DataContainer;

use Contao\E2eTesting\Http\HttpRequest;
use Contao\E2eTesting\ManagedEdition\ManagedEditionConfig;
use Contao\E2eTests\AbstractContaoMonorepoE2ETestCase;
use Contao\InstallationRecipe\Recipe\InstallationRecipe;

class QueryParameterTest extends AbstractContaoMonorepoE2ETestCase
{
    public function testRejectsAnUnknownQueryParameterOfACollection(): void
    {
        $response = self::managedEdition()->send(HttpRequest::get('/contao/api/dc/page?pid=5')->withHeaders([
            'Authorization' => 'Bearer '.self::backendAccessToken('kevin_jones'),
            'Accept' => 'application/ld+json',
        ]));

        $content = $response->getContent(false);
        $detail = $response->toArray(false)['detail'] ?? '';

        $this->assertSame(400, $response->getStatusCode(), $content);
        $this->assertStringContainsString('"pid"', $detail, $content);
    }

    public function testRejectsAnUnknownQueryParameterOfARecord(): void
    {
        $fixtures = self::managedEdition()->database()->fixtures();

        $response = self::managedEdition()->send(HttpRequest::get($fixtures->interpolate('/contao/api/dc/article/{article_main_home}?pid={page_main_home}'))->withHeaders([
            'Authorization' => 'Bearer '.self::backendAccessToken('kevin_jones'),
            'Accept' => 'application/ld+json',
        ]));

        $content = $response->getContent(false);

        $this->assertSame(400, $response->getStatusCode(), $content);
        $this->assertStringContainsString('"pid"', $response->toArray(false)['detail'] ?? '', $content);
    }

    public function testRejectsAnUnknownQueryParameterOfAPatch(): void
    {
        $fixtures = self::managedEdition()->database()->fixtures();
        $path = $fixtures->interpolate('/contao/api/dc/article/{article_main_home}');

        $headers = [
            'Authorization' => 'Bearer '.self::backendAccessToken('kevin_jones'),
            'Accept' => 'application/ld+json',
            'Content-Type' => 'application/merge-patch+json',
        ];

        $response = self::managedEdition()->send(HttpRequest::json('PATCH', $path.'?pid=1')->withHeaders($headers)->withJson(['title' => 'Main website home']));
        $content = $response->getContent(false);

        $this->assertSame(400, $response->getStatusCode(), $content);
        $this->assertStringContainsString('"pid"', $response->toArray(false)['detail'] ?? '', $content);

        $response = self::managedEdition()->send(HttpRequest::json('PATCH', $path)->withHeaders($headers)->withJson(['title' => 'Main website home']));
        $content = $response->getContent(false);

        $this->assertSame(200, $response->getStatusCode(), $content);
        $this->assertSame('Main website home', $response->toArray(false)['title'] ?? null, $content);
    }

    public function testAcceptsSortingAndPagination(): void
    {
        $headers = [
            'Authorization' => 'Bearer '.self::backendAccessToken('kevin_jones'),
            'Accept' => 'application/ld+json',
        ];

        $response = self::managedEdition()->send(HttpRequest::get('/contao/api/dc/user?sort=name&page=1&itemsPerPage=100')->withHeaders($headers));
        $data = $response->toArray(false);

        $this->assertSame(200, $response->getStatusCode(), json_encode($data, JSON_PRETTY_PRINT));

        $names = array_column($data['member'], 'name');
        $sorted = $names;
        sort($sorted, SORT_STRING | SORT_FLAG_CASE);

        $this->assertGreaterThan(2, \count($names));
        $this->assertSame($sorted, $names);

        $response = self::managedEdition()->send(HttpRequest::get('/contao/api/dc/user?sort=name&page=2&itemsPerPage=2')->withHeaders($headers));
        $data = $response->toArray(false);

        $this->assertSame(200, $response->getStatusCode(), json_encode($data, JSON_PRETTY_PRINT));
        $this->assertSame(\array_slice($names, 2, 2), array_column($data['member'], 'name'));
    }

    public function testFiltersAndSearchesLikeTheBackendPanel(): void
    {
        $fixtures = self::managedEdition()->database()->fixtures();

        $collections = [
            '/contao/api/dc/user?'.http_build_query(['filter' => ['admin' => '1'], 'sort' => 'name']) => ['name', ['Administrator', 'Kevin Jones']],
            '/contao/api/dc/user?'.http_build_query(['search' => ['name' => '^admin']]) => ['name', ['Administrator']],
            '/contao/api/dc/user?'.http_build_query(['filter' => ['groups' => '/contao/api/dc/user_group/999999']]) => ['name', []],
            '/contao/api/dc/page?'.http_build_query(['search' => ['title' => 'home']]) => ['title', ['Main website home', 'Microsite home', 'Page mount home']],
            $fixtures->interpolate('/contao/api/dc/article/{article_microsite_home}/content?').http_build_query(['filter' => ['type' => 'table']]) => ['type', ['table']],
        ];

        foreach ($collections as $path => [$field, $expected]) {
            $response = self::managedEdition()->send(HttpRequest::get($path)->withHeaders([
                'Authorization' => 'Bearer '.self::backendAccessToken('kevin_jones'),
                'Accept' => 'application/ld+json',
            ]));

            $data = $response->toArray(false);

            $this->assertSame(200, $response->getStatusCode(), $path.' '.json_encode($data, JSON_PRETTY_PRINT));
            $this->assertSame($expected, array_column($data['member'], $field), $path.' '.json_encode($data, JSON_PRETTY_PRINT));
        }
    }

    public function testRejectsFiltersAndSearchesTheBackendPanelDoesNotOffer(): void
    {
        $requests = [
            '/contao/api/dc/user?'.http_build_query(['filter' => 'admin']) => [400, 'The filter must map each field name to a single value'],
            '/contao/api/dc/user?'.http_build_query(['search' => ['name' => 'a', 'email' => 'b']]) => [400, 'Exactly one search field is supported.'],
            '/contao/api/dc/user?'.http_build_query(['filter' => ['password' => 'x']]) => [422, 'The requested filter "password" is not available in this data container.'],
            '/contao/api/dc/user?'.http_build_query(['search' => ['password' => 'x']]) => [422, 'The requested search field "password" is not available in this data container.'],
            '/contao/api/dc/theme?'.http_build_query(['filter' => ['name' => 'Editorial']]) => [422, 'The requested filter "name" is not available in this data container.'],
            '/contao/api/dc/user?'.http_build_query(['filter' => ['groups' => '1']]) => [422, 'The filter value for "groups" is invalid. Use the IRI of a related record.'],
            '/contao/api/dc/user?'.http_build_query(['filter' => ['groups' => '/contao/api/dc/page/1']]) => [422, 'The filter value for "groups" is invalid. Use the IRI of a related record.'],
        ];

        foreach ($requests as $path => [$status, $detail]) {
            $response = self::managedEdition()->send(HttpRequest::get($path)->withHeaders([
                'Authorization' => 'Bearer '.self::backendAccessToken('kevin_jones'),
                'Accept' => 'application/ld+json',
            ]));

            $content = $response->getContent(false);

            $this->assertSame($status, $response->getStatusCode(), $path.' '.$content);
            $this->assertStringContainsString($detail, $response->toArray(false)['detail'] ?? '', $path.' '.$content);
        }
    }

    public function testFollowsTheNextPageOfALimitedTreeToItsLastRecord(): void
    {
        $collections = [
            '/contao/api/dc/page' => [['Main website', 'Main website home', 'Deep one'], ' Use filter or search to find the other records.'],
            '/contao/api/dc/article' => [['Main website home', 'Deep article', 'Microsite home'], ' Use filter or search to find the other records.'],
            '/contao/api/dc/page?'.http_build_query(['search' => ['title' => 'home|destination']]) => [['Main website home', 'Microsite home', 'Page mount home'], ' Use a more specific filter or search to find the other records.'],
        ];

        $headers = [
            'Authorization' => 'Bearer '.self::backendAccessToken('kevin_jones'),
            'Accept' => 'application/ld+json',
        ];

        foreach ($collections as $path => [$expected, $hint]) {
            $titles = [];
            $next = $path.(str_contains($path, '?') ? '&' : '?').'itemsPerPage=2&page=1';

            while (null !== $next) {
                $response = self::managedEdition()->send(HttpRequest::get($next)->withHeaders($headers));
                $data = $response->toArray(false);

                $this->assertSame(200, $response->getStatusCode(), $next.' '.json_encode($data, JSON_PRETTY_PRINT));
                $this->assertSame(3, $data['totalItems'] ?? null, $next.' '.json_encode($data, JSON_PRETTY_PRINT));
                $this->assertTrue($data['truncated'] ?? null, $next.' '.json_encode($data, JSON_PRETTY_PRINT));

                $titles = [...$titles, ...array_column($data['member'], 'title')];
                $next = $data['view']['next'] ?? null;
            }

            $this->assertSame($expected, $titles, $path);

            $beyond = $path.(str_contains($path, '?') ? '&' : '?').'itemsPerPage=2&page=3';

            $response = self::managedEdition()->send(HttpRequest::get($beyond)->withHeaders($headers));
            $data = $response->toArray(false);

            $this->assertSame(422, $response->getStatusCode(), $beyond.' '.json_encode($data, JSON_PRETTY_PRINT));
            $this->assertSame('The tree listing is limited to 3 records.'.$hint, $data['detail'] ?? '', $beyond);
        }
    }

    public function testReturnsAnArticleBelowMoreAncestorsThanTheTreeRecordLimit(): void
    {
        $response = self::managedEdition()->send(HttpRequest::get('/contao/api/dc/article?'.http_build_query(['search' => ['title' => 'Deep article']]))->withHeaders([
            'Authorization' => 'Bearer '.self::backendAccessToken('kevin_jones'),
            'Accept' => 'application/ld+json',
        ]));

        $data = $response->toArray(false);

        $this->assertSame(200, $response->getStatusCode(), json_encode($data, JSON_PRETTY_PRINT));
        $this->assertSame(['Deep article'], array_column($data['member'], 'title'), json_encode($data, JSON_PRETTY_PRINT));
    }

    public function testReturnsAMatchBelowMoreAncestorsThanTheTreeRecordLimit(): void
    {
        $response = self::managedEdition()->send(HttpRequest::get('/contao/api/dc/page?'.http_build_query(['search' => ['title' => 'Deep target']]))->withHeaders([
            'Authorization' => 'Bearer '.self::backendAccessToken('kevin_jones'),
            'Accept' => 'application/ld+json',
        ]));

        $data = $response->toArray(false);

        $this->assertSame(200, $response->getStatusCode(), json_encode($data, JSON_PRETTY_PRINT));
        $this->assertSame(['Deep target'], array_column($data['member'], 'title'), json_encode($data, JSON_PRETTY_PRINT));
        $this->assertFalse($data['truncated'] ?? null, json_encode($data, JSON_PRETTY_PRINT));
    }

    public function testCountsOnlyTheMatchingPagesTowardsTheTreeRecordLimit(): void
    {
        $headers = [
            'Authorization' => 'Bearer '.self::backendAccessToken('kevin_jones'),
            'Accept' => 'application/ld+json',
        ];

        $query = http_build_query(['search' => ['title' => 'home|destination'], 'itemsPerPage' => 3]);

        $response = self::managedEdition()->send(HttpRequest::get('/contao/api/dc/page?'.$query.'&page=1')->withHeaders($headers));
        $data = $response->toArray(false);

        $this->assertSame(200, $response->getStatusCode(), json_encode($data, JSON_PRETTY_PRINT));
        $this->assertCount(3, $data['member'], json_encode($data, JSON_PRETTY_PRINT));
        $this->assertSame(3, $data['totalItems'] ?? null, json_encode($data, JSON_PRETTY_PRINT));
        $this->assertArrayNotHasKey('next', $data['view'] ?? [], json_encode($data, JSON_PRETTY_PRINT));

        $response = self::managedEdition()->send(HttpRequest::get('/contao/api/dc/page?'.$query.'&page=2')->withHeaders($headers));

        $this->assertSame(422, $response->getStatusCode(), $response->getContent(false));
    }

    public function testReturnsOnlyTheSelectedProperties(): void
    {
        $fixtures = self::managedEdition()->database()->fixtures();

        $headers = [
            'Authorization' => 'Bearer '.self::backendAccessToken('kevin_jones'),
            'Accept' => 'application/ld+json',
        ];

        $response = self::managedEdition()->send(HttpRequest::get('/contao/api/dc/page?'.http_build_query(['properties' => ['title', 'pid'], 'itemsPerPage' => 2]))->withHeaders($headers));
        $data = $response->toArray(false);

        $this->assertSame(200, $response->getStatusCode(), json_encode($data, JSON_PRETTY_PRINT));
        $this->assertCount(2, $data['member'], json_encode($data, JSON_PRETTY_PRINT));

        foreach ($data['member'] as $member) {
            $this->assertSame(['@id', '@type', 'id', 'pid', 'title'], $this->sortedKeys($member), json_encode($data, JSON_PRETTY_PRINT));
        }

        $response = self::managedEdition()->send(HttpRequest::get($fixtures->interpolate('/contao/api/dc/page/{page_main_home}?properties=title'))->withHeaders($headers));
        $data = $response->toArray(false);

        $this->assertSame(200, $response->getStatusCode(), json_encode($data, JSON_PRETTY_PRINT));
        $this->assertSame('Main website home', $data['title'] ?? null, json_encode($data, JSON_PRETTY_PRINT));
        $this->assertSame(['@id', '@type', 'id', 'title'], $this->sortedKeys($data), json_encode($data, JSON_PRETTY_PRINT));

        $requests = [
            '/contao/api/dc/page?properties=title,unknown' => [422, 'The requested property "unknown" is not available in this data container.'],
            '/contao/api/dc/page?'.http_build_query(['properties' => ['author' => ['name']]]) => [400, 'The properties must be a list of field names'],
        ];

        foreach ($requests as $path => [$status, $detail]) {
            $response = self::managedEdition()->send(HttpRequest::get($path)->withHeaders($headers));
            $content = $response->getContent(false);

            $this->assertSame($status, $response->getStatusCode(), $path.' '.$content);
            $this->assertStringContainsString($detail, $response->toArray(false)['detail'] ?? '', $path.' '.$content);
        }
    }

    protected static function createApplicationConfig(): ManagedEditionConfig
    {
        $composer = self::createMonorepoComposerConfig(
            'api-bundle',
            'calendar-bundle',
            'core-bundle',
            'faq-bundle',
            'news-bundle',
            'newsletter-bundle',
        );

        $recipe = InstallationRecipe::create($composer)
            ->withFixtureFile(self::projectDirectory().'/tests/E2E/Fixtures/Backend/users.yaml')
            ->withFixtureFile(self::projectDirectory().'/tests/E2E/Fixtures/Backend/default.yaml')
            ->withFixtureFile(self::projectDirectory().'/tests/E2E/Fixtures/QueryParameters/pages.yaml')
        ;

        return ManagedEditionConfig::create($recipe, self::projectDirectory())
            ->withDcaFile(self::projectDirectory().'/tests/E2E/Fixtures/QueryParameters/tl_article.php')
            ->withDcaFile(self::projectDirectory().'/tests/E2E/Fixtures/QueryParameters/tl_page.php')
        ;
    }

    /**
     * @return list<string>
     */
    private function sortedKeys(array $data): array
    {
        $keys = array_values(array_diff(array_map(strval(...), array_keys($data)), ['@context']));
        sort($keys);

        return $keys;
    }
}
