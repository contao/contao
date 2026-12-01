<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Controller;

use Contao\PageModel;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * @internal
 */
class RedirectController
{
    /**
     * Backwards compatibility with symfony/routing <8.2: use the native type instead
     * of the PHPDoc type once Symfony 8.2 is the minimum version.
     *
     * @param \Symfony\Component\Routing\Controller\RedirectController $controller
     */
    public function __construct(private readonly object $controller)
    {
    }

    public function urlRedirectAction(Request $request, string $path, bool $permanent = false, string|null $scheme = null, int|null $httpPort = null, int|null $httpsPort = null, bool $keepRequestMethod = false): Response
    {
        $response = $this->controller->urlRedirectAction($request, $path, $permanent, $scheme, $httpPort, $httpsPort, $keepRequestMethod);
        $pageModel = $request->attributes->get('pageModel');

        if ($pageModel instanceof PageModel && !$pageModel->useSSL && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=0');
        }

        return $response;
    }
}
