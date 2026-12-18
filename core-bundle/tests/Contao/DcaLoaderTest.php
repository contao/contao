<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Contao;

use Contao\Config;
use Contao\CoreBundle\Tests\TestCase;
use Contao\DcaLoader;
use Contao\System;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Resource\SelfCheckingResourceChecker;
use Symfony\Component\Filesystem\Filesystem;

class DcaLoaderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $container = $this->getContainerWithContaoConfiguration($this->getTempDir());
        System::setContainer($container);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->getTempDir().'/dca-test');

        unset($GLOBALS['TL_DCA'], $GLOBALS['TL_MIME']);

        $this->resetStaticProperties([System::class, Config::class, DcaLoader::class, SelfCheckingResourceChecker::class]);

        parent::tearDown();
    }

    public function testReusesTheDebugCacheWithoutLocatingFilesAgain(): void
    {
        $dir = $this->getTempDir().'/dca-test';
        $source = $dir.'/bundle/dca/tl_example.php';
        new Filesystem()->dumpFile($source, '<?php $GLOBALS["TL_DCA"]["tl_example"] = ["original"];');

        $loader = $this->createDebugLoader();
        $loader->load();

        $this->assertSame(['original'], $GLOBALS['TL_DCA']['tl_example']);

        $locator = $this->createMock(FileLocator::class);
        $locator
            ->expects($this->never())
            ->method('locate')
        ;

        System::getContainer()->set('contao.resource_locator', $locator);
        $this->reloadDca($loader);
        $this->assertSame(['original'], $GLOBALS['TL_DCA']['tl_example']);
    }

    public function testRebuildsTheDebugCacheWhenAnExistingFileChanges(): void
    {
        $dir = $this->getTempDir().'/dca-test';
        $source = $dir.'/bundle/dca/tl_example.php';
        $cache = $dir.'/var/cache/contao/dca/tl_example.php';

        $filesystem = new Filesystem();
        $filesystem->dumpFile($source, '<?php $GLOBALS["TL_DCA"]["tl_example"] = ["original"];');

        $loader = $this->createDebugLoader();
        $loader->load();

        $this->assertSame(['original'], $GLOBALS['TL_DCA']['tl_example']);

        $filesystem->dumpFile($source, '<?php $GLOBALS["TL_DCA"]["tl_example"] = ["changed"];');

        // Symfony compares file modification times at one-second resolution
        $filesystem->touch($source, filemtime($cache) + 1);

        $this->reloadDca($loader);
        $this->assertSame(['changed'], $GLOBALS['TL_DCA']['tl_example']);
    }

    public function testRebuildsTheDebugCacheWhenOverridesAreAddedOrRemoved(): void
    {
        $dir = $this->getTempDir().'/dca-test';
        $filesystem = new Filesystem();
        $source = $dir.'/bundle/dca/tl_example.php';
        $override = $dir.'/app/dca/tl_example.php';
        $filesystem->dumpFile($source, '<?php $GLOBALS["TL_DCA"]["tl_example"] = ["original"];');

        $loader = $this->createDebugLoader();
        $loader->load();

        $this->assertSame(['original'], $GLOBALS['TL_DCA']['tl_example']);

        $filesystem->dumpFile($override, '<?php $GLOBALS["TL_DCA"]["tl_example"][] = "added";');

        $this->reloadDca($loader);
        $this->assertSame(['original', 'added'], $GLOBALS['TL_DCA']['tl_example']);

        $filesystem->remove($override);

        $this->reloadDca($loader);
        $this->assertSame(['original'], $GLOBALS['TL_DCA']['tl_example']);
    }

    public function testRebuildsTheDebugCacheWhenResourcePathsChange(): void
    {
        $dir = $this->getTempDir().'/dca-test';
        $bundle = $dir.'/bundle';
        $app = $dir.'/app';

        $filesystem = new Filesystem();
        $filesystem->dumpFile($bundle.'/dca/tl_example.php', '<?php $GLOBALS["TL_DCA"]["tl_example"][] = "bundle";');
        $filesystem->dumpFile($app.'/dca/tl_example.php', '<?php $GLOBALS["TL_DCA"]["tl_example"][] = "app";');

        $this->createDebugLoader([$bundle])->load();
        $this->assertSame(['bundle'], $GLOBALS['TL_DCA']['tl_example']);

        $this->reloadDca($this->createDebugLoader([$bundle, $app]));
        $this->assertSame(['bundle', 'app'], $GLOBALS['TL_DCA']['tl_example']);

        $this->reloadDca($this->createDebugLoader([$app, $bundle]));
        $this->assertSame(['app', 'bundle'], $GLOBALS['TL_DCA']['tl_example']);

        $this->reloadDca($this->createDebugLoader([$app]));
        $this->assertSame(['app'], $GLOBALS['TL_DCA']['tl_example']);
    }

    public function testThrowsTheSameExceptionWhenLoadingTwice(): void
    {
        // Loading this file twice would cause a "Cannot declare class …, because the
        // name is already in use" error
        new Filesystem()->dumpFile(
            $this->getTempDir().'/var/cache/contao/dca/tl_foo.php',
            \sprintf(
                <<<'EOD'
                    <?php
                        class tl_foo_%s {}
                        throw new Exception('From tl_foo');
                    EOD,
                bin2hex(random_bytes(16)),
            ),
        );

        $firstException = $secondException = null;

        try {
            new DcaLoader('tl_foo')->load();
        } catch (\Throwable $exception) {
            $firstException = $exception;
        }

        try {
            new DcaLoader('tl_foo')->load();
        } catch (\Throwable $exception) {
            $secondException = $exception;
        }

        $this->assertSame($firstException, $secondException);
    }

    private function createDebugLoader(array|null $paths = null): DcaLoader
    {
        $dir = $this->getTempDir().'/dca-test';

        $container = $this->getContainerWithContaoConfiguration($dir);
        $container->setParameter('kernel.debug', true);
        $container->setParameter('contao.resources_paths', $paths ?? [$dir.'/bundle', $dir.'/app']);

        System::setContainer($container);

        return new DcaLoader('tl_example');
    }

    private function reloadDca(DcaLoader $loader): void
    {
        // Simulate a new PHP request as Symfony does in KernelTestCase
        $this->resetStaticProperties([DcaLoader::class, SelfCheckingResourceChecker::class]);

        $loader->load();
    }
}
