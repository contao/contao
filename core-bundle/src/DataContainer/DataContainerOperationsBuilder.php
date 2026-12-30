<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\DataContainer;

use Contao\Backend;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\String\HtmlAttributes;
use Contao\DataContainer;
use Contao\StringUtil;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * @phpstan-import-type Operation from AbstractDataContainerOperationsBuilder
 * @phpstan-import-type ParametricOperation from AbstractDataContainerOperationsBuilder
 *
 * @internal
 */
class DataContainerOperationsBuilder extends AbstractDataContainerOperationsBuilder
{
    private string $table;

    private int|string|null $id = null;

    private bool $primaryOnly = false;

    public function __construct(
        ContaoFramework $framework,
        RequestStack $requestStack,
        private readonly Environment $twig,
        private readonly Security $security,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
        parent::__construct($framework, $requestStack);
    }

    public function __toString(): string
    {
        $operations = $this->cleanOperations();

        if (!$operations) {
            return '';
        }

        return $this->twig->render('@Contao/backend/data_container/operations.html.twig', [
            'id' => $this->id,
            'operations' => $operations,
            'has_primary' => [] !== array_filter(array_column($operations, 'primary'), static fn ($v) => null !== $v),
            'primary_only' => $this->primaryOnly,
            'globalOperations' => false,
        ]);
    }

    public function initialize(string $table, int|string|null $id = null): self
    {
        $this->ensureNotInitialized();

        $builder = clone $this;
        $builder->id = $id;
        $builder->table = $table;
        $builder->operations = [];
        $builder->primaryOnly = false;

        return $builder;
    }

    public function initializeWithButtons(string $table, array $record, DataContainer $dataContainer, callable|null $legacyCallback = null, bool $primaryOnly = false): self
    {
        $builder = $this->initialize($table, $record['id'] ?? null);
        $builder->primaryOnly = $primaryOnly;

        if (!\is_array($GLOBALS['TL_DCA'][$table]['list']['operations'] ?? null)) {
            return $builder;
        }

        foreach ($GLOBALS['TL_DCA'][$table]['list']['operations'] as $k => $v) {
            if ('new' === $k) {
                continue;
            }

            if ('-' === $v) {
                $builder->addSeparator();
                continue;
            }

            $v = \is_array($v) ? $v : [$v];

            if ($builder->primaryOnly && !($v['primary'] ?? false)) {
                continue;
            }

            $operation = $builder->generateOperation($k, $v, $record, $dataContainer, $legacyCallback);

            if ($operation) {
                $builder->append($operation);
            }
        }

        return $builder;
    }

    public function initializeWithHeaderButtons(string $table, array $record, DataContainer $dataContainer, callable|null $legacyCallback = null): self
    {
        $builder = $this->initialize($table, $record['id'] ?? null);

        if (!\is_array($GLOBALS['TL_DCA'][$table]['list']['operations'] ?? null)) {
            return $builder;
        }

        $request = $this->requestStack->getCurrentRequest();

        foreach ($GLOBALS['TL_DCA'][$table]['list']['operations'] as $k => $v) {
            if ('new' === $k) {
                continue;
            }

            // Show edit operation in the header by default (backwards compatibility)
            if ('edit' === $k && !isset($v['showInHeader'])) {
                $v['showInHeader'] = true;
            }

            if (empty($v['showInHeader']) || ('select' === $request?->query->get('act') && !($v['showOnSelect'] ?? null))) {
                continue;
            }

            if ('edit' === $k) {
                $v['attributes'] = new HtmlAttributes($v['attributes'] ?? null)
                    ->add('data-controller', 'contao--modal-selector')
                    ->add('data-action', 'contao--modal-selector#open:prevent')
                    ->set('data-contao--modal-selector-title-value', \sprintf($v['label'][1] ?? '%s', $record['id']))
                    ->set('data-contao--modal-selector-query-value', 'popup=1&nb=1')
                ;
            }

            $v = \is_array($v) ? $v : [$v];

            // Add the parent table to the href
            if (isset($v['href'])) {
                $v['href'] .= '&table='.$table;
            } else {
                $v['href'] = 'table='.$table;
            }

            $operation = $builder->generateOperation($k, $v, $record, $dataContainer, $legacyCallback);

            if ($operation) {
                $builder->append($operation);
            }
        }

        return $builder;
    }

    /**
     * @param "pasteinto"|"pasteafter"|"pastetop"|"pasteroot" $type
     */
    public function addPasteButton(string $type, string $table, string|null $href): self
    {
        $icon = match ($type) {
            'pastetop' => 'pasteafter',
            'pasteroot' => 'pasteinto',
            default => $type,
        };

        [$label, $title] = $this->getLabelAndTitle($table, $type, $this->id);

        if (null === $href) {
            /** @var Operation $operation */
            $operation = [
                'label' => $label,
                'icon' => $icon.'--disabled.svg',
                'primary' => true,
            ];

            $this->append($operation);

            return $this;
        }

        /** @var Operation $operation */
        $operation = [
            'label' => $label,
            'title' => $title,
            'attributes' => new HtmlAttributes('data-action="contao--scroll-offset#store"'),
            'icon' => $icon.'.svg',
            'href' => $href,
            'method' => 'POST',
            'primary' => !str_starts_with($type, 'pastenew'),
        ];

        $this->append($operation);

        return $this;
    }

    /**
     * @param self::CREATE_* $mode
     */
    public function addNewButton(string $mode, string $table, int $pid, int|null $id = null): self
    {
        [$label, $title] = $this->getLabelAndTitle($table, 'pastenew'.$mode, $pid);

        /** @var Operation $operation */
        $operation = [
            'label' => $label,
            'title' => $title,
            'attributes' => new HtmlAttributes($GLOBALS['TL_DCA'][$table]['list']['operations']['new']['attributes'] ?? null)->set('data-action', 'contao--scroll-offset#store'),
            'icon' => $GLOBALS['TL_DCA'][$table]['list']['operations']['new']['icon'] ?? 'new.svg',
            'href' => $this->getNewHref($mode, $pid, $id),
            'method' => $GLOBALS['TL_DCA'][$table]['list']['operations']['new']['method'] ?? 'POST',
            'primary' => $GLOBALS['TL_DCA'][$table]['list']['operations']['new']['primary'] ?? false,
        ];

        $this->append($operation);

        return $this;
    }

    /**
     * @return Operation|null
     */
    private function generateOperation(string $name, array $operation, array $record, DataContainer $dataContainer, callable|null $legacyCallback = null): array|null
    {
        $config = new DataContainerOperation($name, $operation, $record, $dataContainer);

        $this->executeButtonCallback($operation['button_callback'] ?? null, $config, $legacyCallback);

        if (null !== ($html = $config->getHtml())) {
            if ('' === $html) {
                return null;
            }

            return [
                'html' => $html,
                'primary' => $config['primary'] ?? null,
            ];
        }

        $href = $this->generateHref($config, $record);

        if (false !== ($toggle = $this->handleToggle($config, $record, $operation, $href))) {
            return $toggle;
        }

        if ($href && 'show' === $name) {
            $config['attributes'] = new HtmlAttributes($config['attributes'])
                ->add('data-controller', 'contao--modal-selector')
                ->add('data-action', 'contao--modal-selector#open:prevent')
                ->set('data-contao--modal-selector-title-value', $config['title'])
                ->set('data-contao--modal-selector-query-value', 'popup=1')
            ;
        }

        if (null !== ($config['prefetch'] ?? null)) {
            $config['attributes']->set('data-turbo-prefetch', $config['prefetch'] ? 'true' : 'false');
        }

        if ($config['class'] ?? null) {
            $config['attributes']->addClass($config['class']);
        }

        // Add the key as CSS class
        $config['attributes']->addClass($name);

        return [
            'label' => $config['label'],
            'title' => $config['title'],
            'attributes' => $config['attributes'],
            'listAttributes' => $config['listAttributes'],
            'icon' => $config['icon'],
            'iconAttributes' => $config['iconAttributes'],
            'href' => $href,
            'method' => strtoupper($config['method'] ?? 'GET'),
            'primary' => $config['primary'] ?? null,
        ];
    }

    private function generateHref(DataContainerOperation $config, array $record): string|null
    {
        if (null !== $config->getUrl()) {
            return $config->getUrl();
        }

        if (!empty($config['route'])) {
            $params = ['id' => $record['id']];

            return $this->urlGenerator->generate($config['route'], $params);
        }

        if (isset($config['href'])) {
            $request = $this->requestStack->getCurrentRequest();

            return $this->framework->getAdapter(Backend::class)->addToUrl($config['href'].'&id='.$record['id'].($request?->query->get('nb') ? '&nc=1' : ''), addRequestToken: !($config['prefetch'] ?? false) && null === ($config['method'] ?? null));
        }

        return null;
    }

    /**
     * Returns true if this was a toggle operation (which is added to $operations).
     *
     * @return ParametricOperation|false|null
     */
    private function handleToggle(DataContainerOperation $config, array $record, array $operation, string|null $href): array|false|null
    {
        parse_str(StringUtil::decodeEntities($config['href'] ?? $operation['href'] ?? ''), $params);

        if ('toggle' !== ($params['act'] ?? null) || !isset($params['field'])) {
            return false;
        }

        // Do not generate the toggle icon if the user does not have access to the field
        if (
            (
                true !== ($GLOBALS['TL_DCA'][$this->table]['fields'][$params['field']]['toggle'] ?? false)
                && true !== ($GLOBALS['TL_DCA'][$this->table]['fields'][$params['field']]['reverseToggle'] ?? false)
            ) || (
                DataContainer::isFieldExcluded($this->table, $params['field'])
                && !$this->security->isGranted(ContaoCorePermissions::USER_CAN_EDIT_FIELD_OF_TABLE, $this->table.'::'.$params['field'])
            )
        ) {
            return null;
        }

        $icon = $config['icon'];
        $_icon = pathinfo($config['icon'], PATHINFO_FILENAME).'_.'.pathinfo($config['icon'], PATHINFO_EXTENSION);

        if (str_contains($config['icon'], '/')) {
            $_icon = \dirname($config['icon']).'/'.$_icon;
        }

        if ('visible.svg' === $icon) {
            $_icon = 'invisible.svg';
        } elseif ('featured.svg' === $icon) {
            $_icon = 'unfeatured.svg';
        }

        $state = $record[$params['field']] ? 1 : 0;

        if (($config['reverse'] ?? false) || ($GLOBALS['TL_DCA'][$this->table]['fields'][$params['field']]['reverseToggle'] ?? false)) {
            $state = $record[$params['field']] ? 0 : 1;
        }

        if (isset($config['labelEnabled'])) {
            $labelEnabled = $config['labelEnabled'];
        } else {
            $labelEnabled = \is_array($operation['label'] ?? null) && isset($operation['label'][3]) ? $operation['label'][3] : $config['label'];
        }

        if (isset($config['labelDisabled'])) {
            $labelDisabled = $config['labelDisabled'];
        } else {
            $labelDisabled = \is_array($operation['label'] ?? null) && isset($operation['label'][4]) ? $operation['label'][4] : $config['label'];
        }

        if (isset($config['titleDisabled'])) {
            $titleDisabled = $config['titleDisabled'];
        } else {
            $titleDisabled = \is_array($operation['label'] ?? null) && isset($operation['label'][2]) ? \sprintf($operation['label'][2], $record['id']) : $config['title'];
        }

        $attributes = $config['attributes']
            ->set('data-label', $labelEnabled)
            ->set('data-label-disabled', $labelDisabled)
            ->set('data-title', $config['title'])
            ->set('data-title-disabled', $titleDisabled)
            ->add('data-controller', 'contao--toggle-field')
            ->add('data-action', 'contao--scroll-offset#store contao--toggle-field#toggle:prevent')
            ->set('data-contao--toggle-field-row-icon-value', 'visible.svg' === $icon ? 'true' : 'false')
            // Unset the legacy "AjaxRequest.toggleField()" call (see #10769)
            ->unset('onclick', str_contains($config['attributes']['onclick'] ?? '', 'AjaxRequest.toggleField('))
        ;

        $iconAttributes = new HtmlAttributes()
            ->set('data-icon', $icon)
            ->set('data-icon-disabled', $_icon)
            ->set('data-state', $state)
            ->set('data-alt', $config['title'])
            ->set('data-alt-disabled', $titleDisabled)
        ;

        return [
            'label' => $state ? $labelEnabled : $labelDisabled,
            'title' => $state ? $config['title'] : $titleDisabled,
            'attributes' => $attributes,
            'listAttributes' => $config['listAttributes'],
            'icon' => $state ? $icon : $_icon,
            'iconAttributes' => $iconAttributes,
            'href' => $href,
            'method' => strtoupper($config['method'] ?? 'GET'),
            'primary' => $config['primary'] ?? null,
        ];
    }
}
