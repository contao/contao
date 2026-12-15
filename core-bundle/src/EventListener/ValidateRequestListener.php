<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\EventListener;

use Contao\CoreBundle\Routing\ScopeMatcher;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Run after routing (priority 32), once the Contao scope is known.
 *
 * @internal
 */
#[AsEventListener(priority: 31)]
class ValidateRequestListener
{
    public function __construct(private readonly ScopeMatcher $scopeMatcher)
    {
    }

    public function __invoke(RequestEvent $event): void
    {
        // Error-rendering subrequests can retain the rejected request URI.
        if (!$this->scopeMatcher->isContaoMainRequest($event)) {
            return;
        }

        $request = $event->getRequest();

        // Reject ambiguous URL references before processing the Contao request.
        foreach ([$request->getRequestUri(), $request->getPathInfo()] as $path) {
            if (preg_match('(^(?://|/\\\\|[^/]))', $path)) {
                throw new BadRequestHttpException('The request path must start with a single slash.');
            }
        }
    }
}
