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

use Contao\Controller;
use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Twig\Finder\FinderFactory;
use Contao\CoreBundle\Twig\Inspector\InspectionException;
use Contao\CoreBundle\Twig\Inspector\Inspector;
use Contao\DataContainer;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Service\ResetInterface;

class ThemeLayoutListener implements ResetInterface
{
    private array|null $selectedLayoutTypes = null;

    public function __construct(
        private readonly FinderFactory $finderFactory,
        private readonly Inspector $inspector,
        private readonly ContaoFramework $framework,
        private readonly RequestStack $requestStack,
        private readonly Connection $connection,
    ) {
    }

    #[AsCallback(table: 'tl_layout', target: 'fields.template.options')]
    public function getTemplateOptions(DataContainer $dc): array
    {
        if ($this->isLegacy($dc)) {
            return $this->getLegacyOptions();
        }

        if (!$this->isOverrideAll()) {
            return $this->getModernOptions();
        }

        $selectedLayoutTypes = $this->getSelectedLayoutTypes();

        if ([] === $selectedLayoutTypes) {
            return $this->getModernOptions();
        }

        $options = [];

        foreach ($selectedLayoutTypes as $type) {
            $options += match ($type) {
                'default' => $this->getLegacyOptions(),
                default => $this->getModernOptions(),
            };
        }

        return $options;
    }

    #[AsCallback(table: 'tl_layout', target: 'fields.modules.load')]
    public function defineAvailableSlots(string $value, DataContainer $dc): string
    {
        if ($this->isLegacy($dc) || null === ($identifier = $this->getTemplateIdentifier($dc)) || !str_contains($identifier, '/')) {
            return $value;
        }

        try {
            $slots = $this->inspector
                ->inspectTemplate("@Contao/$identifier.html.twig")
                ->getSlots()
            ;
        } catch (InspectionException) {
            $slots = [];
        }

        $GLOBALS['TL_DCA']['tl_layout']['fields']['modules']['eval']['slots'] = $slots;

        return $value;
    }

    #[AsCallback(table: 'tl_layout', target: 'fields.template.attributes')]
    public function adjustFieldsForLegacyType(array $attributes, DataContainer $dc): array
    {
        if ($this->isLegacy($dc)) {
            $attributes['mandatory'] = false;
            $attributes['required'] = false;
            $attributes['submitOnChange'] = false;
        } elseif ($this->isOverrideAll()) {
            if (\in_array('default', $this->getSelectedLayoutTypes(), true)) {
                $attributes['mandatory'] = false;
            }
        }

        return $attributes;
    }

    #[AsCallback(table: 'tl_layout', target: 'config.onbeforesubmit')]
    public function resetTemplateForType(array $values, DataContainer $dc): array
    {
        if (!isset($values['type'])) {
            return $values;
        }

        $current = $dc->getCurrentRecord();

        // Auto-submit still contains the template selected for the previous layout type.
        if ($current['type'] !== $values['type'] && (!isset($values['template']) || 'auto' === $this->requestStack->getCurrentRequest()?->request->get('SUBMIT_TYPE'))) {
            $values['template'] = '';
        }

        return $values;
    }

    public function reset(): void
    {
        $this->selectedLayoutTypes = null;
    }

    private function isLegacy(DataContainer $dc): bool
    {
        $request = $this->requestStack->getCurrentRequest();
        $type = $request?->request->get('type');

        if (null !== $type && 'auto' !== $request?->request->get('SUBMIT_TYPE')) {
            return 'default' === $type;
        }

        if ('default' === $type) {
            return true;
        }

        $currentRecord = $dc->getCurrentRecord();

        return null !== $currentRecord && 'default' === $currentRecord['type'];
    }

    private function getTemplateIdentifier(DataContainer $dc): string|null
    {
        return $this->requestStack->getCurrentRequest()?->request->get('template') ?? $dc->getCurrentRecord()['template'] ?? null;
    }

    private function isOverrideAll(): bool
    {
        return 'overrideAll' === $this->requestStack->getCurrentRequest()?->query->get('act');
    }

    private function getSelectedLayoutTypes(): array
    {
        if (null !== $this->selectedLayoutTypes) {
            return $this->selectedLayoutTypes;
        }

        $selectedIds = $this->requestStack->getSession()->all()['CURRENT']['IDS'] ?? [];

        if ([] === $selectedIds) {
            return $this->selectedLayoutTypes = [];
        }

        return $this->selectedLayoutTypes = $this->connection->fetchFirstColumn(
            'SELECT DISTINCT type FROM tl_layout WHERE id IN (?) ORDER BY type ASC',
            [$selectedIds],
            [ArrayParameterType::INTEGER],
        );
    }

    private function getLegacyOptions(): array
    {
        return $this->framework
            ->getAdapter(Controller::class)
            ->getTemplateGroup('fe_')
        ;
    }

    /**
     * @return array<string, string>
     */
    private function getModernOptions(): array
    {
        return $this->finderFactory
            ->create()
            ->identifier('page/layout')
            ->extension('html.twig')
            ->withVariants()
            ->excludePartials()
            ->asTemplateOptions(false)
        ;
    }
}
