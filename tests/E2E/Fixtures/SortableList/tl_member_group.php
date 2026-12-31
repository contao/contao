<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

$GLOBALS['TL_DCA']['tl_member_group']['config']['notSortable'] = true;
$GLOBALS['TL_DCA']['tl_member_group']['list']['sorting']['fields'] = ['sorting'];

$GLOBALS['TL_DCA']['tl_member_group']['fields']['sorting'] = [
    'sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0],
];
