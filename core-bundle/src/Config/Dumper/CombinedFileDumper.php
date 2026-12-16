<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Config\Dumper;

use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

/**
 * Combines multiple files into one PHP file.
 */
class CombinedFileDumper implements DumperInterface
{
    private FileCombiner $combiner;

    public function __construct(
        private readonly Filesystem $filesystem,
        LoaderInterface $loader,
        private readonly string $cacheDir,
    ) {
        $this->combiner = new FileCombiner($loader);
    }

    /**
     * @throws \InvalidArgumentException
     */
    public function setHeader(string $header): void
    {
        $this->combiner = $this->combiner->withHeader($header);
    }

    public function dump(array|string $files, string $cacheFile, array $options = []): void
    {
        $cachePath = Path::join($this->cacheDir, $cacheFile);
        $content = $this->combiner->combine($files, $cachePath, $options['type'] ?? null);

        $this->filesystem->dumpFile($cachePath, $content);
    }
}
