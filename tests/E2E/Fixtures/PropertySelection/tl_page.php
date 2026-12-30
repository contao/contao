<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

$GLOBALS['TL_DCA']['tl_page']['config']['onload_callback'][] = static function (): void {
    unset($GLOBALS['TL_DCA']['tl_page']['fields']['robots']);
};
