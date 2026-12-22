<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Security\User;

use Contao\StringUtil;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Column;

class ImplicitAdminUsers
{
    private const IMPLICIT_ADMIN_VALUES = [
        'modules' => [
            'tpl_editor' => 'TemplateEditor',
            'settings' => 'SettingsModule',
        ],
        'themes' => [
            'theme_import' => 'ThemeImport',
            'layout' => 'ThemeLayout',
        ],
        'elements' => [
            'unfiltered_html' => 'UnfilteredHtml',
        ],
        'frontendModules' => [
            'unfiltered_html' => 'UnfilteredHtml',
            'listing' => 'ListingModule',
        ],
        'alexf' => [
            'tl_module::list_table' => 'ListingModule',
            'tl_module::list_fields' => 'ListingModule',
            'tl_module::list_where' => 'ListingModule',
            'tl_module::list_search' => 'ListingModule',
            'tl_module::list_sort' => 'ListingModule',
            'tl_module::list_info' => 'ListingModule',
            'tl_module::list_info_where' => 'ListingModule',
            'tl_content::unfilteredHtml' => 'UnfilteredHtml',
            'tl_module::unfilteredHtml' => 'UnfilteredHtml',
        ],
    ];

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param 'tl_user'|'tl_user_group' $table
     */
    public function getImplicitAdminWarnings(string $table): array
    {
        $tableColumns = array_fill_keys(
            array_map(
                static fn (Column $column): string => $column->getName(),
                $this->connection->createSchemaManager()->listTableColumns($table),
            ),
            true,
        );

        $messagePrefix = match ($table) {
            'tl_user' => 'user',
            'tl_user_group' => 'group',
        };

        $condition = match ($table) {
            'tl_user' => "admin = 0 AND inherit != 'group' AND ",
            'tl_user_group' => '',
        };

        $queries = [];
        $parameters = [];

        foreach (self::IMPLICIT_ADMIN_VALUES as $column => $values) {
            if (!isset($tableColumns[$column])) {
                continue;
            }

            foreach ($values as $value => $warningMessage) {
                $queries[] = \sprintf(
                    'SELECT ? FROM DUAL WHERE EXISTS(SELECT * FROM %s WHERE %s%s LIKE ?)',
                    $this->connection->quoteIdentifier($table),
                    $condition,
                    $this->connection->quoteIdentifier($column),
                );

                $parameters[] = "$messagePrefix$warningMessage";
                $parameters[] = "%\"$value\"%";
            }
        }

        return $this->connection->executeQuery(implode(' UNION ', $queries).' ORDER BY 1', $parameters)->fetchFirstColumn();
    }

    /**
     * @return list<string>
     */
    public function getNewlyGrantedValues(string $field, mixed $currentValue, mixed $newValue): array
    {
        if (!isset(self::IMPLICIT_ADMIN_VALUES[$field])) {
            return [];
        }

        $currentValue = StringUtil::deserialize($currentValue);
        $newValue = StringUtil::deserialize($newValue);

        if (!\is_array($newValue)) {
            return [];
        }

        return array_values(array_filter(
            array_keys(self::IMPLICIT_ADMIN_VALUES[$field]),
            static fn (string $value): bool => \in_array($value, $newValue, true) && (!\is_array($currentValue) || !\in_array($value, $currentValue, true)),
        ));
    }
}
