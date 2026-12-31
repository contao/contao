<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\ManagerBundle\Tests\HttpKernel;

use App\Entity\FooEntity;
use App\EventListener\InvalidListener;
use App\EventListener\ValidListener;
use App\FrontendModule\LegacyModule;
use App\Messenger\UnionTypeMessage;
use App\Model\FooModel;
use AppBundle\AppBundle;
use Contao\ManagerBundle\Api\ManagerConfig;
use Contao\ManagerBundle\ContaoManager\Plugin as ManagerPlugin;
use Contao\ManagerBundle\ContaoManagerBundle;
use Contao\ManagerBundle\Fixtures\HttpKernel\BuildDirKernel;
use Contao\ManagerBundle\Fixtures\HttpKernel\CacheWarmerBundle;
use Contao\ManagerBundle\HttpKernel\ContaoCache;
use Contao\ManagerBundle\HttpKernel\ContaoKernel;
use Contao\ManagerPlugin\Bundle\BundleLoader;
use Contao\ManagerPlugin\Bundle\Config\BundleConfig;
use Contao\ManagerPlugin\Bundle\Config\ModuleConfig;
use Contao\ManagerPlugin\Config\ConfigPluginInterface;
use Contao\ManagerPlugin\PluginLoader;
use Contao\TestCase\ContaoTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\Config\FileLocatorInterface;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\Config\Resource\ClassExistenceResource;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\ParameterBag\EnvPlaceholderParameterBag;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\HttpFoundation\Request;

class ContaoKernelTest extends ContaoTestCase
{
    private false|string $shellVerbosityBackup;

    protected function setUp(): void
    {
        parent::setUp();

        $this->backupServerEnvGetPost();

        $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'prod';

        $this->shellVerbosityBackup = getenv('SHELL_VERBOSITY');
    }

    protected function tearDown(): void
    {
        $filesystem = new Filesystem();
        $filesystem->remove(__DIR__.'/../Fixtures/src/HttpKernel/WithAppNamespace/var');
        $filesystem->remove(__DIR__.'/../Fixtures/src/HttpKernel/WithInvalidNamespace/var');
        $filesystem->remove(__DIR__.'/../Fixtures/src/HttpKernel/WithMixedNamespace/var');

        putenv('SHELL_VERBOSITY'.(false === $this->shellVerbosityBackup ? '' : '='.$this->shellVerbosityBackup));

        $this->restoreServerEnvGetPost();
        $this->resetStaticProperties([ManagerPlugin::class, ContaoKernel::class, Request::class, EnvPlaceholderParameterBag::class, ClassExistenceResource::class]);

        parent::tearDown();
    }

    public function testResetsTheBundleLoaderOnShutdown(): void
    {
        $bundleLoader = $this->createStub(BundleLoader::class);

        $kernel = $this->getKernel($this->getTempDir());
        $kernel->setBundleLoader($bundleLoader);
        $kernel->boot();

        $this->assertSame($bundleLoader, $kernel->getBundleLoader());

        $kernel->shutdown();

        $this->assertNotSame($bundleLoader, $kernel->getBundleLoader());
    }

    public function testDoesNotResetsTheBundleLoaderOnShutdownIfKernelIsNotBooted(): void
    {
        $bundleLoader = $this->createStub(BundleLoader::class);

        $kernel = $this->getKernel($this->getTempDir());
        $kernel->setBundleLoader($bundleLoader);

        $this->assertSame($bundleLoader, $kernel->getBundleLoader());

        $kernel->shutdown();

        $this->assertSame($bundleLoader, $kernel->getBundleLoader());
    }

    public function testRegisterBundles(): void
    {
        $bundleLoader = $this->createMock(BundleLoader::class);
        $bundleLoader
            ->expects($this->once())
            ->method('getBundleConfigs')
            ->willReturn([new BundleConfig(ContaoManagerBundle::class)])
        ;

        $kernel = $this->getKernel($this->getTempDir());
        $kernel->setBundleLoader($bundleLoader);

        $bundles = $kernel->registerBundles();

        $this->assertArrayHasKey(ContaoManagerBundle::class, $bundles);
        $this->assertArrayNotHasKey(AppBundle::class, $bundles);
    }

    #[RunInSeparateProcess]
    public function testRegistersAppBundle(): void
    {
        $bundleLoader = $this->createMock(BundleLoader::class);
        $bundleLoader
            ->expects($this->once())
            ->method('getBundleConfigs')
            ->willReturn([new BundleConfig(ContaoManagerBundle::class)])
        ;

        $kernel = $this->getKernel($this->getTempDir());
        $kernel->setBundleLoader($bundleLoader);

        include __DIR__.'/../Fixtures/src/HttpKernel/AppBundle.php';

        $bundles = $kernel->registerBundles();

        $this->assertArrayHasKey(ContaoManagerBundle::class, $bundles);
        $this->assertArrayHasKey(AppBundle::class, $bundles);
    }

    #[RunInSeparateProcess]
    public function testRegistersTheLegacyModules(): void
    {
        include __DIR__.'/../Fixtures/src/HttpKernel/AppBundle.php';

        $this->expectUserDeprecationMessageMatches('/Using the legacy module "foo" is deprecated/');

        $projectDir = $this->getTempDir();

        new Filesystem()->mkdir([
            Path::join($projectDir, 'system/modules/foo'),
            Path::join($projectDir, 'system/modules/bar'),
        ]);

        $bundleLoader = $this->createStub(BundleLoader::class);
        $bundleLoader
            ->method('getBundleConfigs')
            ->willReturn([
                new ModuleConfig('foo'),
                new BundleConfig(AppBundle::class),
                new ModuleConfig('bar'),
            ])
        ;

        ContaoKernel::setProjectDir($projectDir);

        // Boot twice to restore the bundles from the cache
        for ($i = 0; $i < 2; ++$i) {
            $kernel = new ContaoKernel('prod', false);
            $kernel->setPluginLoader($this->createStub(PluginLoader::class));
            $kernel->setBundleLoader($bundleLoader);
            $kernel->boot();

            $this->assertSame(['foo', 'AppBundle', 'bar'], array_keys($kernel->getBundles()));
            $this->assertSame(['foo', 'AppBundle', 'bar'], array_keys($kernel->getContainer()->getParameter('kernel.bundles')));

            $kernel->shutdown();
        }
    }

    public function testDoesNotLoadTheBundleConfigsWithoutLegacyModules(): void
    {
        $projectDir = $this->getTempDir();

        new Filesystem()->mkdir(Path::join($projectDir, 'system/modules'));

        $bundleLoader = $this->createMock(BundleLoader::class);
        $bundleLoader
            ->expects($this->never())
            ->method('getBundleConfigs')
        ;

        $kernel = $this->getKernel($projectDir);
        $kernel->setBundleLoader($bundleLoader);

        $this->assertSame([], $kernel->getBundles());
    }

    public function testThrowsExceptionIfProjectDirIsNotSet(): void
    {
        $this->expectException('LogicException');
        $this->expectExceptionMessage('ContaoKernel::setProjectDir() must be called to initialize the Contao kernel');

        $kernel = new ContaoKernel('prod', false);
        $kernel->getProjectDir();
    }

    public function testGetCacheDir(): void
    {
        $kernel = $this->getKernel($this->getTempDir());

        $this->assertSame(
            Path::normalize($kernel->getProjectDir()).'/var/cache/prod',
            Path::normalize($kernel->getCacheDir()),
        );
    }

    public function testGetBuildDirDefaultsToTheCacheDir(): void
    {
        $kernel = $this->getKernel($this->getTempDir());

        $this->assertSame($kernel->getCacheDir(), $kernel->getBuildDir());
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testGetBuildDirFromRelativeEnvVar(): void
    {
        $_SERVER['APP_BUILD_DIR'] = 'var/build';

        $kernel = $this->getKernel($this->getTempDir());

        $this->assertSame(
            Path::normalize($kernel->getProjectDir()).'/var/build/prod',
            Path::normalize($kernel->getBuildDir()),
        );
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testGetBuildDirFromAbsoluteEnvVar(): void
    {
        $_SERVER['APP_BUILD_DIR'] = '/custom/build';

        $kernel = $this->getKernel($this->getTempDir());

        $this->assertSame('/custom/build/prod', Path::normalize($kernel->getBuildDir()));
    }

    public function testBootsWithACustomBuildDir(): void
    {
        $bundleLoader = $this->createStub(BundleLoader::class);
        $bundleLoader
            ->method('getBundleConfigs')
            ->willReturn([new BundleConfig(CacheWarmerBundle::class)])
        ;

        $pluginLoader = $this->createStub(PluginLoader::class);

        ContaoKernel::setProjectDir($this->getTempDir());

        $kernel = new BuildDirKernel('prod', true);
        $kernel->setPluginLoader($pluginLoader);
        $kernel->setBundleLoader($bundleLoader);
        $kernel->boot();

        // The optional cache warmer must have been able to use the synthetic plugin
        // loader service while the container was being initialized
        $this->assertSame($pluginLoader, $kernel->getContainer()->get('contao_manager.plugin_loader'));

        $warmerFile = Path::join($kernel->getCacheDir(), 'plugin-loader-warmer');

        $this->assertFileExists($warmerFile);
        $this->assertSame($pluginLoader::class, file_get_contents($warmerFile));
    }

    public function testGetLogDir(): void
    {
        $kernel = $this->getKernel($this->getTempDir());

        $this->assertSame(
            Path::normalize($kernel->getProjectDir()).'/var/log',
            Path::normalize($kernel->getLogDir()),
        );
    }

    public function testSetsDisabledPackagesInPluginLoader(): void
    {
        $config = $this->createMock(ManagerConfig::class);
        $config
            ->expects($this->once())
            ->method('all')
            ->willReturn([
                'contao_manager' => [
                    'disabled_packages' => ['foo/bar'],
                ],
            ])
        ;

        ContaoKernel::setProjectDir($this->getTempDir());

        $kernel = new ContaoKernel('prod', true);
        $kernel->setManagerConfig($config);

        $pluginLoader = $kernel->getPluginLoader();

        $this->assertSame(['foo/bar'], $pluginLoader->getDisabledPackages());
    }

    #[DataProvider('containerConfigurationProvider')]
    public function testRegisterContainerConfiguration(string $projectDir, string $env, array $expectedResult): void
    {
        $files = [];

        $container = $this->createStub(ContainerBuilder::class);
        $container
            ->method('fileExists')
            ->willReturnCallback(static fn (string $path) => \in_array(basename($path), $expectedResult, true))
        ;

        $loader = $this->createStub(LoaderInterface::class);
        $loader
            ->method('load')
            ->willReturnCallback(
                static function ($resource) use ($container, $env, &$files) {
                    if ($resource instanceof \Closure) {
                        return $resource($container, $env);
                    }

                    $files[] = basename($resource);

                    return null;
                },
            )
        ;

        $kernel = $this->getKernel($projectDir, $env);
        $kernel->registerContainerConfiguration($loader);

        $this->assertSame($expectedResult, $files);
    }

    public static function containerConfigurationProvider(): iterable
    {
        yield [
            __DIR__.'/../Fixtures/src/HttpKernel/WithParametersYml',
            'prod',
            ['parameters.yaml', 'parameters.yaml'],
        ];

        yield [
            __DIR__.'/../Fixtures/src/HttpKernel/WithConfigDevYml',
            'dev',
            ['config_dev.yaml'],
        ];

        yield [
            __DIR__.'/../Fixtures/src/HttpKernel/WithConfigYml',
            'prod',
            ['config.yaml'],
        ];

        yield [
            __DIR__.'/../Fixtures/src/HttpKernel/WithConfigsYml',
            'prod',
            ['config_prod.yaml', 'services.yaml'],
        ];

        yield [
            __DIR__.'/../Fixtures/src/HttpKernel/WithConfigsPhp',
            'prod',
            ['services.php'],
        ];

        yield [
            __DIR__.'/../Fixtures/src/HttpKernel/WithConfigsXml',
            'prod',
            ['services.xml'],
        ];

        yield [
            __DIR__.'/../Fixtures/src/HttpKernel/WithAppNamespace',
            'prod',
            ['services.php'],
        ];

        yield [
            static::getTempDir(),
            'prod',
            [],
        ];
    }

    public function testAutowiresSrcFiles(): void
    {
        include_once __DIR__.'/../Fixtures/src/HttpKernel/AutowireSrc/src/Entity/FooEntity.php';
        include_once __DIR__.'/../Fixtures/src/HttpKernel/AutowireSrc/src/EventListener/InvalidListener.php';
        include_once __DIR__.'/../Fixtures/src/HttpKernel/AutowireSrc/src/EventListener/ValidListener.php';
        include_once __DIR__.'/../Fixtures/src/HttpKernel/AutowireSrc/src/FrontendModule/LegacyModule.php';
        include_once __DIR__.'/../Fixtures/src/HttpKernel/AutowireSrc/src/Messenger/UnionTypeMessage.php';
        include_once __DIR__.'/../Fixtures/src/HttpKernel/AutowireSrc/src/Model/FooModel.php';

        $projectDir = __DIR__.'/../Fixtures/src/HttpKernel/AutowireSrc';
        $container = new ContainerBuilder(new ParameterBag(['kernel.project_dir' => $projectDir]));

        $locator = $this->createStub(FileLocatorInterface::class);
        $locator
            ->method('locate')
            ->willReturnArgument(0)
        ;

        $innerLoader = new PhpFileLoader($container, $locator);

        $loader = $this->createMock(LoaderInterface::class);
        $loader
            ->expects($this->exactly(2))
            ->method('load')
            ->willReturnCallback(
                function ($resource) use ($container, $innerLoader) {
                    if ($resource instanceof \Closure) {
                        return $resource($container, 'prod');
                    }

                    $this->assertSame(Path::join(__DIR__, '../../skeleton/config/services.php'), $resource);

                    return $innerLoader->load($resource);
                },
            )
        ;

        $kernel = $this->getKernel($projectDir);
        $kernel->registerContainerConfiguration($loader);

        $this->assertFalse($container->hasDefinition(FooEntity::class));
        $this->assertFalse($container->hasDefinition(InvalidListener::class));
        $this->assertTrue($container->hasDefinition(ValidListener::class));
        $this->assertFalse($container->hasDefinition(LegacyModule::class));
        $this->assertTrue($container->hasDefinition(UnionTypeMessage::class));
        $this->assertFalse($container->hasDefinition(FooModel::class));
    }

    public function testDoesNotAutowireSrcFilesIfAppNamespaceIsRegistered(): void
    {
        include_once __DIR__.'/../Fixtures/src/HttpKernel/AutowireSrc/src/Entity/FooEntity.php';
        include_once __DIR__.'/../Fixtures/src/HttpKernel/AutowireSrc/src/EventListener/InvalidListener.php';
        include_once __DIR__.'/../Fixtures/src/HttpKernel/AutowireSrc/src/EventListener/ValidListener.php';
        include_once __DIR__.'/../Fixtures/src/HttpKernel/AutowireSrc/src/FrontendModule/LegacyModule.php';
        include_once __DIR__.'/../Fixtures/src/HttpKernel/AutowireSrc/src/Messenger/UnionTypeMessage.php';
        include_once __DIR__.'/../Fixtures/src/HttpKernel/AutowireSrc/src/Model/FooModel.php';

        $projectDir = __DIR__.'/../Fixtures/src/HttpKernel/AutowireSrc';
        $container = new ContainerBuilder(new ParameterBag(['kernel.project_dir' => $projectDir]));

        // Create a fake definition to stop services.php from loading anything
        $container->setDefinition('App\\Foobar', new Definition());

        $locator = $this->createStub(FileLocatorInterface::class);
        $locator
            ->method('locate')
            ->willReturnArgument(0)
        ;

        $innerLoader = new PhpFileLoader($container, $locator);

        $loader = $this->createMock(LoaderInterface::class);
        $loader
            ->expects($this->exactly(2))
            ->method('load')
            ->willReturnCallback(
                function ($resource) use ($container, $innerLoader) {
                    if ($resource instanceof \Closure) {
                        return $resource($container, 'prod');
                    }

                    $this->assertSame(Path::join(__DIR__, '../../skeleton/config/services.php'), $resource);

                    return $innerLoader->load($resource);
                },
            )
        ;

        $kernel = $this->getKernel($projectDir);
        $kernel->registerContainerConfiguration($loader);

        $this->assertSame(['service_container', 'App\\Foobar'], array_keys($container->getDefinitions()));
    }

    public function testRegisterContainerConfigurationLoadsPlugins(): void
    {
        $container = $this->createStub(ContainerBuilder::class);

        $loader = $this->createStub(LoaderInterface::class);
        $loader
            ->method('load')
            ->willReturnCallback(
                static function ($resource) use ($container) {
                    if ($resource instanceof \Closure) {
                        return $resource($container, 'prod');
                    }

                    return null;
                },
            )
        ;

        $pluginLoader = $this->createMock(PluginLoader::class);
        $pluginLoader
            ->expects($this->atLeastOnce())
            ->method('getInstancesOf')
            ->willReturn([$this->mockConfigPlugin($loader), $this->mockConfigPlugin($loader)])
        ;

        $kernel = $this->getKernel($this->getTempDir());
        $kernel->setPluginLoader($pluginLoader);
        $kernel->registerContainerConfiguration($loader);
    }

    public function testGetHttpCache(): void
    {
        $kernel = $this->getKernel($this->getTempDir());
        $cache = $kernel->getHttpCache();

        $this->assertSame($cache, $kernel->getHttpCache());
    }

    public function testSetsRequestTrustedProxiesFromEnvVars(): void
    {
        $this->assertSame([], Request::getTrustedProxies());
        $this->assertSame(-1, Request::getTrustedHeaderSet());

        $_SERVER['TRUSTED_PROXIES'] = '1.1.1.1,2.2.2.2';

        ContaoKernel::fromRequest($this->getTempDir(), Request::create('/'));

        $this->assertSame(['1.1.1.1', '2.2.2.2'], Request::getTrustedProxies());
        $this->assertSame(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO, Request::getTrustedHeaderSet());

        unset($_SERVER['TRUSTED_PROXIES']);
    }

    public function testSetsRequestTrustedHostsFromEnvVars(): void
    {
        $this->assertSame([], Request::getTrustedHosts());

        $_SERVER['TRUSTED_PROXIES'] = '1.1.1.1,2.2.2.2';
        $_SERVER['TRUSTED_HOSTS'] = '1.1.1.1,2.2.2.2,example.com';

        ContaoKernel::fromRequest($this->getTempDir(), Request::create('/'));

        $this->assertSame(['{1.1.1.1}i', '{2.2.2.2}i', '{example.com}i'], Request::getTrustedHosts());
        $this->assertSame(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_HOST, Request::getTrustedHeaderSet());

        unset($_SERVER['TRUSTED_HOSTS']);
    }

    public function testDoesNotEnableRequestHttpMethodParameterOverride(): void
    {
        $this->assertFalse(Request::getHttpMethodParameterOverride());

        ContaoKernel::fromRequest($this->getTempDir(), Request::create('/'));

        $this->assertFalse(Request::getHttpMethodParameterOverride());
    }

    public function testSetsProjectDirFromInput(): void
    {
        $tempDir = realpath($this->getTempDir());
        $kernel = ContaoKernel::fromInput($tempDir, new ArgvInput(['help']));

        $this->assertSame($tempDir, $kernel->getProjectDir());
    }

    public function testCreatesProdKernelWithoutConsoleArgument(): void
    {
        $input = new ArgvInput(['help']);
        $kernel = ContaoKernel::fromInput($this->getTempDir(), $input);

        $this->assertSame('prod', $kernel->getEnvironment());
        $this->assertFalse($kernel->isDebug());
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testCreatesDevKernelFromConsoleArgument(): void
    {
        $input = new ArgvInput(['help', '--env=dev']);
        $kernel = ContaoKernel::fromInput($this->getTempDir(), $input);

        $this->assertSame('dev', $kernel->getEnvironment());
        $this->assertTrue($kernel->isDebug());
    }

    public function testThrowsExceptionOnInvalidConsoleEnvironment(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The Contao Managed Edition only supports the "dev" and "prod" environments');

        $input = new ArgvInput(['list', '--env=foo']);
        ContaoKernel::fromInput($this->getTempDir(), $input);
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testReturnsTheContaoKernelInDevMode(): void
    {
        $_SERVER['APP_ENV'] = 'dev';

        $tempDir = realpath($this->getTempDir());
        $kernel = ContaoKernel::fromRequest($tempDir, Request::create('/'));

        $this->assertInstanceOf(ContaoKernel::class, $kernel);
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testReturnsTheContaoCacheInProdMode(): void
    {
        unset($_SERVER['APP_ENV'], $_ENV['APP_ENV'], $_ENV['DISABLE_HTTP_CACHE'], $_SERVER['DISABLE_HTTP_CACHE']);

        $tempDir = realpath($this->getTempDir());
        $kernel = ContaoKernel::fromRequest($tempDir, Request::create('/'));

        $this->assertInstanceOf(ContaoCache::class, $kernel);
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testCreatesDevKernelFromAppEnvVar(): void
    {
        $_SERVER['APP_ENV'] = 'dev';

        $input = new ArgvInput(['help']);
        $kernel = ContaoKernel::fromInput($this->getTempDir(), $input);

        $this->assertSame('dev', $kernel->getEnvironment());
        $this->assertTrue($kernel->isDebug());
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testCreatesProdKernelFromAppEnvVar(): void
    {
        $_SERVER['APP_ENV'] = 'prod';

        $input = new ArgvInput(['help']);
        $kernel = ContaoKernel::fromInput($this->getTempDir(), $input);

        $this->assertSame('prod', $kernel->getEnvironment());
        $this->assertFalse($kernel->isDebug());
    }

    public function testCreatesTheCalledKernelClassFromInput(): void
    {
        $kernel = BuildDirKernel::fromInput($this->getTempDir(), new ArgvInput(['help']));

        $this->assertInstanceOf(BuildDirKernel::class, $kernel);
        $this->assertSame(Path::join($kernel->getProjectDir(), 'var/build', 'prod'), $kernel->getBuildDir());
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testCreatesTheCalledKernelClassFromRequest(): void
    {
        $_SERVER['APP_ENV'] = 'dev';

        $kernel = BuildDirKernel::fromRequest($this->getTempDir(), Request::create('/'));

        $this->assertInstanceOf(BuildDirKernel::class, $kernel);
        $this->assertSame(Path::join($kernel->getProjectDir(), 'var/build', 'dev'), $kernel->getBuildDir());
    }

    /**
     * Returns a kernel with a plugin loader mock.
     */
    private function getKernel(string $projectDir, string $env = 'prod'): ContaoKernel
    {
        $pluginLoader = $this->createStub(PluginLoader::class);
        $pluginLoader
            ->method('getInstancesOf')
            ->willReturn([])
        ;

        ContaoKernel::setProjectDir($projectDir);

        $kernel = new ContaoKernel($env, true);
        $kernel->setPluginLoader($pluginLoader);

        return $kernel;
    }

    private function mockConfigPlugin(LoaderInterface $loader): ConfigPluginInterface&MockObject
    {
        $plugin = $this->createMock(ConfigPluginInterface::class);
        $plugin
            ->expects($this->once())
            ->method('registerContainerConfiguration')
            ->with($loader, [])
        ;

        return $plugin;
    }
}
