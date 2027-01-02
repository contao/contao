<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Controller;

use Contao\CoreBundle\Filesystem\FileDownloadHelper;
use Contao\CoreBundle\Filesystem\MountManager;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class FileStreamController
{
    public function __construct(private readonly FileDownloadHelper $fileDownloadHelper)
    {
    }

    #[Route('_file_download/{_scope}/{path}',
        name: 'contao_file_download',
        requirements: ['_scope' => 'frontend|backend', 'path' => '.+'],
        methods: ['GET'],
    )]
    public function __invoke(Request $request, string $path): Response
    {
        return $this->fileDownloadHelper->handleRequest($request, $path);
    }

    // TODO: Remove in Contao 7. Previously signed URLs can remain valid for up to a year.
    #[Route('_file_stream/{path}',
        name: 'contao_file_stream',
        requirements: ['path' => '.+'],
        defaults: ['_scope' => 'frontend'],
        methods: ['GET'],
    )]
    public function legacy(Request $request, string $path, MountManager $mountManager): Response
    {
        return $this->fileDownloadHelper->handleLegacyRequest($request, $path, $mountManager);
    }
}
