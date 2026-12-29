<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao;

/*
 * Replacements for the PHP upload functions, which only work in a real HTTP
 * request. They are resolved by the Contao namespace before the global ones.
 */

function is_uploaded_file(string $filename): bool
{
    return is_file($filename);
}

function move_uploaded_file(string $from, string $to): bool
{
    return rename($from, $to);
}
