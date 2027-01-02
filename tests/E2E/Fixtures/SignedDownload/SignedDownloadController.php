<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace App\Controller;

use Contao\CoreBundle\Filesystem\FileDownloadHelper;
use Contao\CoreBundle\Filesystem\PublicUri\TemporaryAccessOption;
use Contao\CoreBundle\Filesystem\Reference\FilesystemReference;
use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;
use Symfony\Component\HttpFoundation\Response;

final class SignedDownloadController
{
    public function __construct(
        private readonly FileDownloadHelper $downloads,
        private readonly VirtualFilesystemInterface $files,
    ) {
    }

    public function __invoke(): Response
    {
        return new Response($this->downloads->generateUrl(
            new FilesystemReference($this->files, 'private/dummy.jpg'),
            new TemporaryAccessOption(60, 'dummy'),
        ));
    }
}
