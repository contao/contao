<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

$GLOBALS['TL_DCA']['tl_user_group']['list']['sorting']['fields'] = ['sorting', 'name'];

$GLOBALS['TL_DCA']['tl_user_group']['fields']['sorting'] = [
    'sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0],
];
