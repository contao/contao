<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Controller\Backend;

use Contao\CoreBundle\InsertTag\InsertTagSuggestions;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * @internal
 */
#[Route('%contao.backend.route_prefix%/_insert_tag_suggestions', name: 'contao_backend_insert_tag_suggestions', defaults: ['_scope' => 'backend'], methods: ['GET'])]
class InsertTagSuggestionsController extends AbstractBackendController
{
    public function __construct(private readonly InsertTagSuggestions $suggestions)
    {
    }

    public function __invoke(): JsonResponse
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        return new JsonResponse($this->suggestions->getAll());
    }
}
