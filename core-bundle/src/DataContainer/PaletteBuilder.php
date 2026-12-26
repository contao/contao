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

use Contao\CoreBundle\Exception\AccessDeniedException;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\DataContainer;
use Contao\DC_Table;
use Contao\StringUtil;
use Contao\System;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Attribute\AttributeBag;

/**
 * @internal
 */
class PaletteBuilder
{
    public function __construct(
        private readonly ContaoFramework $framework,
        private readonly RequestStack $requestStack,
        private readonly Security $security,
        private readonly Connection $connection,
    ) {
    }

    /**
     * Return the name of the current palette.
     */
    public function getPalette(string $table, int $id, DataContainer $dc): string
    {
        $palette = $GLOBALS['TL_DCA'][$table]['palettes']['default'] ?? '';

        // Check whether there are selector fields
        if (!empty($GLOBALS['TL_DCA'][$table]['palettes']['__selector__'])) {
            $sValues = [];
            $subpalettes = [];

            try {
                $currentRow = $dc->getCurrentRecord($id, $table);
            } catch (AccessDeniedException) {
                $currentRow = null;
            }

            // Get selector values from DB
            if (null !== $currentRow) {
                $request = $this->requestStack->getCurrentRequest();

                foreach ($GLOBALS['TL_DCA'][$table]['palettes']['__selector__'] as $name) {
                    $trigger = $currentRow[$name] ?? null;

                    // Overwrite the trigger
                    if ($request?->request->get('FORM_SUBMIT') === $table) {
                        $key = 'editAll' === $request->query->get('act') ? $name.'_'.$id : $name;

                        if (null !== $request->request->get($key)) {
                            $trigger = $request->request->get($key);
                        }
                    }

                    if ('checkbox' === ($GLOBALS['TL_DCA'][$table]['fields'][$name]['inputType'] ?? null) && !($GLOBALS['TL_DCA'][$table]['fields'][$name]['eval']['multiple'] ?? null)) {
                        if ($trigger) {
                            $sValues[] = $name;

                            // Look for a subpalette
                            if (isset($GLOBALS['TL_DCA'][$table]['subpalettes'][$name])) {
                                $subpalettes[$name] = $GLOBALS['TL_DCA'][$table]['subpalettes'][$name];
                            }
                        }
                    } else {
                        // Use string comparison to allow "0"
                        if ('' !== (string) $trigger) {
                            $sValues[] = (string) $trigger;
                        }

                        $key = $name.'_'.$trigger;

                        // Look for a subpalette
                        if (isset($GLOBALS['TL_DCA'][$table]['subpalettes'][$key])) {
                            $subpalettes[$name] = $GLOBALS['TL_DCA'][$table]['subpalettes'][$key];
                        }
                    }
                }
            }

            // Build possible palette names from the selector values
            if ([] === $sValues) {
                $names = ['default'];
            } elseif (\count($sValues) > 1) {
                foreach ($sValues as $k => $v) {
                    // Unset selectors that just trigger sub-palettes (see #3738)
                    if (isset($GLOBALS['TL_DCA'][$table]['subpalettes'][$v])) {
                        unset($sValues[$k]);
                    }
                }

                $names = $this->combiner($sValues);
            } else {
                $names = [$sValues[0]];
            }

            // Get an existing palette
            foreach ($names as $paletteName) {
                if (isset($GLOBALS['TL_DCA'][$table]['palettes'][$paletteName])) {
                    $palette = $GLOBALS['TL_DCA'][$table]['palettes'][$paletteName];
                    break;
                }
            }

            $palette = self::addFieldGroups($palette, $table);

            // Include sub-palettes
            foreach ($subpalettes as $k => $v) {
                $palette = preg_replace('/\b'.preg_quote($k, '/').'\b/i', $k.',['.$k.'],'.$v.',[EOF]', $palette);
            }
        }

        // Call onpalette_callback
        if (\is_array($GLOBALS['TL_DCA'][$table]['config']['onpalette_callback'] ?? null)) {
            $systemAdapter = $this->framework->getAdapter(System::class);

            foreach ($GLOBALS['TL_DCA'][$table]['config']['onpalette_callback'] as $callback) {
                if (\is_array($callback)) {
                    $palette = $systemAdapter->importStatic($callback[0])->{$callback[1]}($palette, $dc);
                } elseif (\is_callable($callback)) {
                    $palette = $callback($palette, $dc);
                }
            }
        }

        return self::addFieldGroups($palette, $table);
    }

    /**
     * @return array<int, array{
     *     key: string,
     *     class: string,
     *     fields: array<int, string>
     * }>
     */
    public function getBoxes(string $palette, string $table, bool $addMetaFields = false, array|null $selectedFields = null): array
    {
        $boxes = [];
        $fieldsetStates = $this->getFieldsetStates($table);

        // Add meta fields if the current user is an administrator
        if ($addMetaFields && $this->security->isGranted('ROLE_ADMIN')) {
            $adminFields = $this->getAdminFields($table);

            if (null !== $selectedFields) {
                $adminFields = array_values(array_intersect($adminFields, $selectedFields));
            }

            if ([] !== $adminFields) {
                $boxes[-1] = [
                    'key' => '',
                    'class' => '',
                    'fields' => $adminFields,
                ];
            }
        }

        foreach (StringUtil::trimsplit(';', $palette) as $k => $v) {
            $emptyCount = 1;

            $boxes[$k] = [
                'key' => '',
                'class' => '',
                'fields' => [],
            ];

            foreach (StringUtil::trimsplit(',', $v) as $vv) {
                // Legend start/stop marker
                if (preg_match('/^{.*}$/', $vv)) {
                    [$key, $class] = explode(':', substr($vv, 1, -1)) + ['', ''];

                    // Convert the ":hide" suffix from the DCA
                    if ('hide' === $class) {
                        $class = 'collapsed';
                    }

                    // Override the class if the session has a state
                    if (isset($fieldsetStates[$key])) {
                        $class = ($fieldsetStates[$key] ? '' : 'collapsed');
                    }

                    $boxes[$k]['key'] = $key;
                    $boxes[$k]['class'] = $class;

                    continue;
                }

                if (preg_match('/^\[.*]$/', $vv)) {
                    // Do not count subpalette start/stop markers when checking if box is empty
                    ++$emptyCount;
                } elseif (
                    !\is_array($GLOBALS['TL_DCA'][$table]['fields'][$vv] ?? null)
                    || (null !== $selectedFields && !\in_array($vv, $selectedFields, true))
                    || (
                        DataContainer::isFieldExcluded($table, $vv)
                        && !$this->security->isGranted(ContaoCorePermissions::USER_CAN_EDIT_FIELD_OF_TABLE, $table.'::'.$vv)
                    )
                ) {
                    // Skip the field if it does not exist or is excluded for current user
                    continue;
                }

                $boxes[$k]['fields'][] = $vv;
            }

            // Unset a box if it does not contain any fields
            if (\count($boxes[$k]['fields']) < $emptyCount) {
                unset($boxes[$k]);

                continue;
            }

            $boxes[$k]['fields'] = $this->addFieldGroupMarkers($boxes[$k]['fields'], $table);
        }

        return $boxes;
    }

    public static function addFieldGroups(string $palette, string $table): string
    {
        $fields = $GLOBALS['TL_DCA'][$table]['fields'] ?? [];
        $names = StringUtil::trimsplit('[,;]', $palette);
        $parents = [];

        foreach ($names as $name) {
            $parents[(string) ($fields[$name]['eval']['group'] ?? '')] = $name;
        }

        unset($parents['']);

        if ([] === $parents) {
            return $palette;
        }

        $palette = new Palette($palette);

        foreach (array_diff_key($fields, array_flip($names)) as $name => $config) {
            $group = (string) ($config['eval']['group'] ?? '');

            if (isset($parents[$group])) {
                $palette->addField((string) $name, $parents[$group]);
                $parents[$group] = (string) $name;
            }
        }

        return $palette->toString();
    }

    /**
     * @return array{label: string, class: string}|null
     */
    public function getFieldGroup(string $marker, string $table): array|null
    {
        if (!preg_match('/^\[group_(.+)]$/', $marker, $matches)) {
            return null;
        }

        $config = $GLOBALS['TL_DCA'][$table]['fields'][$matches[1]] ?? null;

        if (!isset($config['eval']['group'])) {
            return null;
        }

        $classes = StringUtil::trimsplit(' ', $config['eval']['tl_class'] ?? '');

        return [
            'label' => ((array) ($config['label'] ?? null))[0] ?? $matches[1],
            'class' => implode(' ', preg_grep('/^(w\d+|clr|long)$/', $classes)),
        ];
    }

    /**
     * Generates possible palette names from an array by taking the first value and
     * either adding or not adding the following values.
     */
    public function combiner(array $names): array
    {
        $return = [''];
        $names = array_values($names);

        foreach ($names as $name) {
            $buffer = [];

            foreach ($return as $k => $v) {
                $buffer[] = 0 === $k % 2 ? $v : $v.$name;
                $buffer[] = 0 === $k % 2 ? $v.$name : $v;
            }

            $return = $buffer;
        }

        return array_filter($return);
    }

    private function addFieldGroupMarkers(array $fields, string $table): array
    {
        if (!is_a(DataContainer::getDriverForTable($table) ?? '', DC_Table::class, true)) {
            return $fields;
        }

        $groups = [];

        foreach (array_unique($fields) as $name) {
            $groups[(string) ($GLOBALS['TL_DCA'][$table]['fields'][$name]['eval']['group'] ?? '')][] = $name;
        }

        unset($groups['']);

        foreach (array_filter($groups, static fn (array $group) => \count($group) > 1) as $group) {
            $position = array_search($group[0], $fields, true);
            $fields = array_values(array_diff($fields, $group));
            array_splice($fields, $position, 0, ['[group_'.$group[0].']', ...$group, '[EOF]']);
        }

        return $fields;
    }

    private function getFieldsetStates(string $table): array
    {
        /** @var AttributeBag $objSessionBag */
        $objSessionBag = $this->requestStack->getSession()->getBag('contao_backend');
        $fieldsetStates = $objSessionBag->get('fieldset_states');

        return $fieldsetStates[$table] ?? [];
    }

    private function getAdminFields(string $table): array
    {
        $adminFields = [];
        $table = $this->connection->createSchemaManager()->introspectTableByUnquotedName($table);

        if ($table->hasColumn('pid')) {
            $adminFields[] = 'pid';
        }

        if ($table->hasColumn('sorting')) {
            $adminFields[] = 'sorting';
        }

        return $adminFields;
    }
}
