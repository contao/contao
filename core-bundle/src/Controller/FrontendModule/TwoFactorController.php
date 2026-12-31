<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Controller\FrontendModule;

use Contao\CoreBundle\Controller\ContentElement\TwoFactorController as TwoFactorControllerContentElement;
use Contao\CoreBundle\DependencyInjection\Attribute\AsFrontendModule;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Routing\ScopeMatcher;
use Contao\CoreBundle\Security\TwoFactor\Authenticator;
use Contao\CoreBundle\Security\TwoFactor\BackupCodeManager;
use Contao\CoreBundle\Security\TwoFactor\TrustedDeviceManager;
use Contao\CoreBundle\Twig\FragmentTemplate;
use Contao\FrontendUser;
use Contao\ModuleModel;
use Contao\PageModel;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use ParagonIE\ConstantTime\Base32;
use Scheb\TwoFactorBundle\Security\Authentication\Exception\InvalidTwoFactorCodeException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Contracts\Translation\TranslatorInterface;

trigger_deprecation('contao/core-bundle', '5.7', 'Using "%s" is deprecated and will no longer work in Contao 7. Use the "%s" class instead.', TwoFactorController::class, TwoFactorControllerContentElement::class);

/**
 * @internal
 *
 * @deprecated Deprecated since Contao 5.7, to be removed in Contao 7;
 *             use Contao\CoreBundle\Controller\ContentElement\TwoFactorController instead.
 */
#[AsFrontendModule(category: 'user', template: 'mod_two_factor')]
class TwoFactorController extends AbstractFrontendModuleController
{
    public static function getSubscribedServices(): array
    {
        $services = parent::getSubscribedServices();
        $services['contao.framework'] = ContaoFramework::class;
        $services['contao.routing.scope_matcher'] = ScopeMatcher::class;
        $services['contao.security.two_factor.authenticator'] = Authenticator::class;
        $services['security.authentication_utils'] = AuthenticationUtils::class;
        $services['translator'] = TranslatorInterface::class;
        $services['contao.security.two_factor.trusted_device_manager'] = TrustedDeviceManager::class;
        $services['contao.security.two_factor.backup_code_manager'] = BackupCodeManager::class;
        $services['database_connection'] = Connection::class;

        return $services;
    }

    protected function getResponse(FragmentTemplate $template, ModuleModel $model, Request $request): Response
    {
        $user = $this->getUser();
        $pageModel = $request->attributes->get('pageModel');

        if (!$user instanceof FrontendUser || !$pageModel instanceof PageModel) {
            return new Response('', Response::HTTP_NO_CONTENT);
        }

        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY', null, 'Full authentication is required to configure the two-factor authentication.');

        $template->set('enforceTwoFactor', $pageModel->enforceTwoFactor);
        $template->set('targetPath', $this->generateContentUrl($pageModel));

        $translator = $this->container->get('translator');

        // Inform the user if 2FA is enforced
        if ($pageModel->enforceTwoFactor) {
            $template->set('message', $translator->trans('MSC.twoFactorEnforced', [], 'contao_default'));
        }

        $enable = 'enable' === $request->query->get('2fa');

        if (!$user->useTwoFactor && $pageModel->enforceTwoFactor) {
            $enable = true;
        }

        if ($enable) {
            $adapter = $this->getContaoAdapter(PageModel::class);
            $redirectPage = $model->jumpTo > 0 ? $adapter->findById($model->jumpTo) : null;
            $return = $this->generateContentUrl($redirectPage instanceof PageModel ? $redirectPage : $pageModel, [], UrlGeneratorInterface::ABSOLUTE_URL);

            if ($response = $this->enableTwoFactor($template, $request, $user, $return)) {
                return $response;
            }
        }

        $formId = $request->request->get('FORM_SUBMIT');

        if ('tl_two_factor_disable' === $formId && ($response = $this->disableTwoFactor($user, $pageModel))) {
            return $response;
        }

        try {
            $template->set('backupCodes', json_decode((string) $user->backupCodes, true, 512, JSON_THROW_ON_ERROR));
        } catch (\JsonException) {
            $template->set('backupCodes', []);
        }

        if ('tl_two_factor_generate_backup_codes' === $formId) {
            $template->set('showBackupCodes', true);
            $template->set('backupCodes', $this->container->get('contao.security.two_factor.backup_code_manager')->generateBackupCodes($user));
        }

        if ('tl_two_factor_clear_trusted_devices' === $formId) {
            $this->container->get('contao.security.two_factor.trusted_device_manager')->clearTrustedDevices($user);
        }

        $template->set('isEnabled', (bool) $user->useTwoFactor);
        $template->set('href', $this->generateContentUrl($pageModel, ['2fa' => 'enable'], UrlGeneratorInterface::ABSOLUTE_URL));
        $template->set('trustedDevices', $this->container->get('contao.security.two_factor.trusted_device_manager')->getTrustedDevices($user));

        return $template->getResponse();
    }

    private function enableTwoFactor(FragmentTemplate $template, Request $request, FrontendUser $user, string $return): Response|null
    {
        $translator = $this->container->get('translator');
        $authenticator = $this->container->get('contao.security.two_factor.authenticator');
        $exception = $this->container->get('security.authentication_utils')->getLastAuthenticationError();

        if ($exception instanceof InvalidTwoFactorCodeException) {
            $template->set('message', $translator->trans('ERR.invalidTwoFactor', [], 'contao_default'));
        }

        // Validate the verification code
        if ('tl_two_factor' === $request->request->get('FORM_SUBMIT')) {
            if ($authenticator->validateCode($user, $request->request->get('verify'))) {
                // Enable 2FA
                $this->container->get('database_connection')->update(
                    'tl_member',
                    ['useTwoFactor' => true],
                    ['id' => $user->id],
                    ['useTwoFactor' => Types::BOOLEAN],
                );

                $this->container->get('contao.security.two_factor.trusted_device_manager')->clearTrustedDevices($user);

                return new RedirectResponse($return);
            }

            $template->set('message', $translator->trans('ERR.invalidTwoFactor', [], 'contao_default'));
        }

        // Generate the secret
        if (!$user->secret) {
            $this->container->get('database_connection')->update(
                'tl_member',
                ['secret' => random_bytes(128)],
                ['id' => $user->id],
            );
        }

        $template->set('enable', true);
        $template->set('secret', Base32::encodeUpperUnpadded($user->secret));
        $template->set('qrCode', base64_encode($authenticator->getQrCode($user, $request)));

        return null;
    }

    private function disableTwoFactor(FrontendUser $user, PageModel $pageModel): Response|null
    {
        // Return if 2FA is already disabled
        if (!$user->useTwoFactor) {
            return null;
        }

        $this->container->get('database_connection')->update(
            'tl_member',
            ['secret' => null, 'useTwoFactor' => false, 'backupCodes' => null],
            ['id' => $user->id],
            ['useTwoFactor' => Types::BOOLEAN],
        );

        // Clear all trusted devices
        $this->container->get('contao.security.two_factor.trusted_device_manager')->clearTrustedDevices($user);

        return new RedirectResponse($this->generateContentUrl($pageModel, [], UrlGeneratorInterface::ABSOLUTE_URL));
    }
}
