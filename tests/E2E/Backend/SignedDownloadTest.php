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

use Contao\E2eTesting\ManagedEdition\ManagedEditionConfig;
use Contao\E2eTests\AbstractContaoMonorepoE2ETestCase;
use Contao\InstallationRecipe\File\FileMapping;
use Contao\InstallationRecipe\Recipe\InstallationRecipe;

class SignedDownloadTest extends AbstractContaoMonorepoE2ETestCase
{
    use BackendTestTrait;

    protected static function createApplicationConfig(): ManagedEditionConfig
    {
        $composer = self::createMonorepoComposerConfig('core-bundle');
        $fixtures = self::projectDirectory().'/tests/E2E/Fixtures/SignedDownload';

        $recipe = InstallationRecipe::create($composer)
            ->withFixtureFile(self::fixtureDirectory().'/'.self::FIXTURE_USERS)
            ->withConfigFile(self::configDirectory().'/security.yaml')
            ->withConfigFile($fixtures.'/services.yaml')
            ->withFileMapping(new FileMapping($fixtures.'/routes.yaml', 'config/routes.yaml'))
            ->withFileMapping(new FileMapping($fixtures.'/SignedDownloadController.php', 'src/Controller/SignedDownloadController.php'))
            ->withFileMapping(new FileMapping(self::projectDirectory().'/core-bundle/tests/Fixtures/images/dummy.jpg', 'files/private/dummy.jpg'))
        ;

        return ManagedEditionConfig::create($recipe, self::projectDirectory());
    }

    public function testDownloadsUseTheIssuingFirewall(): void
    {
        // The same browser is authenticated in the backend and anonymous in the frontend.
        $page = $this->login()->page();

        foreach (['backend', 'frontend'] as $scope) {
            $result = $page->evaluate(
                <<<'JS'
                    async scope => {
                        const url = new URL(await (await fetch('/_test/download/' + scope)).text());
                        const response = await fetch(url);
                        return [url.pathname, url.searchParams.has('t'), response.status, response.headers.get('Content-Type')];
                    }
                    JS,
                $scope,
            );

            $this->assertSame(['/_file_download/'.$scope.'/private/dummy.jpg', 'backend' === $scope, 200, 'image/jpeg'], $result);
        }
    }
}
