<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

use Contao\ManagerBundle\Runtime\ApplicationFactory;
use Symfony\Component\HttpFoundation\Request;

// Suppress error messages (see #1422)
@ini_set('display_errors', '0');

// System maintenance mode comes first as it has to work even if the vendor directory does not exist
if (file_exists(__DIR__.'/../var/maintenance.html')) {
    $contents = file_get_contents(__DIR__.'/../var/maintenance.html');

    http_response_code(503);
    header('Content-Type: text/html; charset=UTF-8');
    header('Content-Length: '.strlen((string) $contents));
    header('Cache-Control: no-store');

    die($contents);
}

require_once __DIR__.'/../vendor/autoload_runtime.php';

return static fn (Request $request) => new ApplicationFactory(dirname(__DIR__))->createHttpKernel($request, true);
