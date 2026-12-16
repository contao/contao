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
use OTPHP\TOTP;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

class TurboFormSubmissionTest extends AbstractContaoMonorepoE2ETestCase
{
    use BackendTestTrait;

    public function testShowsAnErrorIfTheTwoFactorCodeIsInvalid(): void
    {
        $backend = $this->login();
        $backend->visit('/contao?do=security&act=enable');

        $backend->page()->locator('#verify')->fill('000000');
        $backend->clickButton('.tl_two_factor_form button[type="submit"]');

        $this->assertSelectorExists('.two-factor p.tl_error');
    }

    public function testRemovesTheTrustedDevicesFromTheList(): void
    {
        self::managedEdition()->resetDatabase();

        $backend = $this->login();
        $secret = $this->enableTwoFactor($backend);

        $backend->visit('/contao/logout');
        $backend->submitLogin(
            self::managedEdition()->database()->fixtures()->value('kevin_jones', 'username'),
            self::backendPassword('kevin_jones'),
        );
        $backend->page()->locator('#verify')->fill(TOTP::create($secret, clock: new NativeClock())->now());
        $backend->check('trusted');
        $backend->waitForNavigation(static fn () => $backend->clickButton('button[name="login"]'));
        $this->assertBackendLogin($backend, self::managedEdition()->database()->fixtures()->value('kevin_jones', 'username'));

        $backend->visit('/contao?do=security');
        $backend->waitFor('.tl_trusted_devices tbody tr');

        $backend->clickButton('.tl_trusted_devices button[type="submit"]');

        $this->assertSelectorTextContains('.tl_trusted_devices', 'Currently there are no trusted devices.');
    }

    public function testShowsAnErrorIfTheNewTemplateExists(): void
    {
        $backend = $this->login();
        $backend->visit('/contao?do=tpl_editor&key=new_tpl');

        $this->copyToTemplatesDirectory($backend->page()->locator('#ctrl_original')->inputValue());
        $backend->clickButton('#create');

        $this->assertSelectorTextContains('.tl_message .tl_error', 'exists already');
    }

    private function enableTwoFactor(BackendBrowser $backend): string
    {
        $backend->visit('/contao?do=security&act=enable');

        $secret = $backend->page()->locator('.tl_two_factor_form code')->textContent();
        $code = TOTP::create($secret, clock: new NativeClock())->now();

        $backend->page()->locator('#verify')->fill($code);
        $backend->waitForNavigation(static fn () => $backend->clickButton('.tl_two_factor_form button[type="submit"]'));

        return $secret;
    }

    private function copyToTemplatesDirectory(string $template): void
    {
        $directory = self::managedEdition()->directory();

        (new Filesystem())->copy(Path::join($directory, $template), Path::join($directory, 'templates', basename($template)));
    }
}
