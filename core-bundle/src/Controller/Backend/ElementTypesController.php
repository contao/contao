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

use Contao\Controller;
use Contao\CoreBundle\DataContainer\ElementTypes;
use Contao\System;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * @internal
 */
#[Route(
    '%contao.backend.route_prefix%/element-types',
    name: 'contao_backend_element_types',
    defaults: ['_scope' => 'backend'],
    methods: ['GET'],
)]
#[IsGranted('ROLE_USER')]
class ElementTypesController extends AbstractBackendController
{
    public function __construct(private readonly ElementTypes $elementTypes)
    {
    }

    public function __invoke(Request $request): Response
    {
        $this->initializeContaoFramework();
        $this->getContaoAdapter(System::class)->loadLanguageFile('modules');
        $this->getContaoAdapter(Controller::class)->loadDataContainer('tl_content');

        return $this->render(
            '@Contao/backend/element_type_picker/types.html.twig',
            [
                'frame_id' => $request->headers->get('Turbo-Frame', 'element-types'),
                'groups' => $this->elementTypes->getAllowed(
                    $request->query->getString('ptable') ?: null,
                    $request->query->getInt('pid') ?: null,
                ),
            ],
            includeChromeContext: false,
        );
    }
}
