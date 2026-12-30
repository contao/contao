<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\EventListener\DataContainer;

use Contao\BackendUser;
use Contao\CoreBundle\DataContainer\ElementTypes;
use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\DataContainer;
use Contao\DC_Table;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * @internal
 */
class ElementTypePickerListener
{
    public function __construct(
        private readonly ContentElementTypeListener $contentElementTypeListener,
        private readonly ElementTypes $elementTypes,
        private readonly Security $security,
        private readonly RequestStack $requestStack,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly Environment $twig,
    ) {
    }

    #[AsCallback(table: 'tl_content', target: 'config.onload', priority: -16)]
    public function setSubmittedType(DC_Table $dc): void
    {
        $request = $this->requestStack->getCurrentRequest();

        if (!$request?->isMethod('POST') || 'create' !== $request->query->get('act') || !$this->canEditType()) {
            return;
        }

        $type = $request->request->getString('type');
        $allowedTypes = array_merge(...array_values($this->contentElementTypeListener->getAllowedElements($dc->parentTable, $dc->currentPid)));

        if (\in_array($type, $allowedTypes, true)) {
            $GLOBALS['TL_DCA']['tl_content']['fields']['type']['default'] = $type;
        }
    }

    #[AsCallback(table: 'tl_content', target: 'config.onload', priority: -16)]
    public function enablePicker(DC_Table $dc): void
    {
        $user = $this->security->getUser();

        if (!$user instanceof BackendUser || $user->doNotUseTypePicker || !$this->canEditType()) {
            return;
        }

        $GLOBALS['TL_DCA']['tl_content']['list']['sorting']['typePicker'] = $this->getParameters($dc, $user);

        $GLOBALS['TL_DCA']['tl_content']['list']['operations']['new'] = [
            'listAttributes' => 'class="has-separator"',
            'primary' => true,
            ...$GLOBALS['TL_DCA']['tl_content']['list']['operations']['new'] ?? [],
        ];

        // There is no current type if multiple elements are overridden
        if ('overrideAll' === $this->requestStack->getCurrentRequest()?->query->get('act')) {
            return;
        }

        // The picker replaces the select menu and sets its value
        $GLOBALS['TL_DCA']['tl_content']['fields']['type']['eval']['chosen'] = false;

        $GLOBALS['TL_DCA']['tl_content']['fields']['type']['wizard'][] = fn (DC_Table $dc): string => $this->twig->render('@Contao/backend/element_type_picker/field.html.twig', [
            'type_picker' => $this->getParameters($dc, $user),
            'select_id' => 'ctrl_'.$dc->inputName,
            'current' => $this->elementTypes->get((string) $dc->value),
        ]);
    }

    private function canEditType(): bool
    {
        return !DataContainer::isFieldExcluded('tl_content', 'type')
            || $this->security->isGranted(ContaoCorePermissions::USER_CAN_EDIT_FIELD_OF_TABLE, 'tl_content::type');
    }

    private function getParameters(DC_Table $dc, BackendUser $user): array
    {
        return [
            'url' => $this->urlGenerator->generate('contao_backend_element_types', ['ptable' => $dc->parentTable, 'pid' => $dc->currentPid]),
            'storage_key' => 'contao--element-types-'.$user->id,
        ];
    }
}
