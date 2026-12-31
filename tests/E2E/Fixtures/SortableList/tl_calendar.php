<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

$GLOBALS['TL_DCA']['tl_calendar']['list']['sorting']['fields'] = ['sorting'];
$GLOBALS['TL_DCA']['tl_calendar']['list']['label']['group_callback'] = static fn (string $group, int $mode, string $field, array $row): string => 'Category '.$row['title'][0];

$GLOBALS['TL_DCA']['tl_calendar']['fields']['sorting'] = [
    'sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0],
];
