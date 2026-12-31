<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

use Contao\DataContainer;

$GLOBALS['TL_DCA']['tl_member']['list']['sorting']['mode'] = DataContainer::MODE_SORTED;
$GLOBALS['TL_DCA']['tl_member']['list']['sorting']['fields'] = ['sorting'];

$GLOBALS['TL_DCA']['tl_member']['fields']['sorting'] = [
    'sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0],
];
