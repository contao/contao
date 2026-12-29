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
use PHPUnit\Framework\Attributes\DataProvider;

class PropertySelectionTest extends AbstractContaoMonorepoE2ETestCase
{
    public function testKeepsTheSelectedPropertiesOnEveryPage(): void
    {
        $titles = [];
        $pages = 0;
        $next = '/contao/api/dc/page?'.http_build_query(['search' => ['title' => 'home'], 'properties' => ['title'], 'itemsPerPage' => 2, 'page' => 1]);

        while (null !== $next) {
            $response = self::managedEdition()->send(HttpRequest::get($next)->withHeaders([
                'Authorization' => 'Bearer '.self::backendAccessToken('kevin_jones'),
                'Accept' => 'application/ld+json',
            ]));

            $data = $response->toArray(false);

            $this->assertSame(200, $response->getStatusCode(), $next.' '.json_encode($data, JSON_PRETTY_PRINT));

            foreach ($data['member'] as $member) {
                $this->assertEqualsCanonicalizing(['@id', '@type', 'id', 'title'], array_keys($member), $next.' '.json_encode($data, JSON_PRETTY_PRINT));
            }

            $titles = [...$titles, ...array_column($data['member'], 'title')];
            $next = $data['view']['next'] ?? null;
            ++$pages;
        }

        $this->assertSame(2, $pages);
        $this->assertSame(['Main website home', 'Microsite home', 'Page mount home'], $titles);
    }

    #[DataProvider('provideRemovedProperties')]
    public function testRejectsPropertiesRemovedByAnOnloadCallback(string $path, string $property): void
    {
        $path = self::managedEdition()->database()->fixtures()->interpolate($path).'?properties='.$property;

        $response = self::managedEdition()->send(HttpRequest::get($path)->withHeaders([
            'Authorization' => 'Bearer '.self::backendAccessToken('kevin_jones'),
            'Accept' => 'application/ld+json',
        ]));

        $content = $response->getContent(false);

        $this->assertSame(422, $response->getStatusCode(), $path.' '.$content);
        $this->assertSame('The requested property "'.$property.'" is not available in this data container.', $response->toArray(false)['detail'] ?? null, $path.' '.$content);
    }

    public static function provideRemovedProperties(): iterable
    {
        yield 'record' => ['/contao/api/dc/article/{article_main_home}/content/{content_hyperlink}', 'imageUrl'];
        yield 'collection' => ['/contao/api/dc/page', 'robots'];
    }

    public function testReturnsAPropertyRemovedForAnotherElementType(): void
    {
        $path = self::managedEdition()->database()->fixtures()->interpolate('/contao/api/dc/article/{article_microsite_home}/content/{content_table}?properties=imageUrl');

        $response = self::managedEdition()->send(HttpRequest::get($path)->withHeaders([
            'Authorization' => 'Bearer '.self::backendAccessToken('kevin_jones'),
            'Accept' => 'application/ld+json',
        ]));

        $content = $response->getContent(false);

        $this->assertSame(200, $response->getStatusCode(), $content);
        $this->assertArrayHasKey('imageUrl', $response->toArray(false), $content);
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
            ->withFixtureFile(self::projectDirectory().'/tests/E2E/Fixtures/PropertySelection/content.yaml')
        ;

        return ManagedEditionConfig::create($recipe, self::projectDirectory())
            ->withDcaFile(self::projectDirectory().'/tests/E2E/Fixtures/PropertySelection/tl_page.php')
        ;
    }
}
