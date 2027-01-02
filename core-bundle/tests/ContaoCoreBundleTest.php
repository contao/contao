<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests;

use Contao\CoreBundle\ContaoCoreBundle;
use Contao\CoreBundle\DependencyInjection\Compiler\AccessDecisionStrategyPass;
use Contao\CoreBundle\DependencyInjection\Compiler\AddAssetsPackagesPass;
use Contao\CoreBundle\DependencyInjection\Compiler\AddAvailableTransportsPass;
use Contao\CoreBundle\DependencyInjection\Compiler\AddCronJobsPass;
use Contao\CoreBundle\DependencyInjection\Compiler\AddCrossEnvCachePass;
use Contao\CoreBundle\DependencyInjection\Compiler\AddInsertTagsPass;
use Contao\CoreBundle\DependencyInjection\Compiler\AddNativeTransportFactoryPass;
use Contao\CoreBundle\DependencyInjection\Compiler\AddResourcesPathsPass;
use Contao\CoreBundle\DependencyInjection\Compiler\ConfigureFilesystemPass;
use Contao\CoreBundle\DependencyInjection\Compiler\CrawlerPass;
use Contao\CoreBundle\DependencyInjection\Compiler\DataContainerCallbackPass;
use Contao\CoreBundle\DependencyInjection\Compiler\IntlInstalledLocalesAndCountriesPass;
use Contao\CoreBundle\DependencyInjection\Compiler\LoggerChannelPass;
use Contao\CoreBundle\DependencyInjection\Compiler\MakeServicesPublicPass;
use Contao\CoreBundle\DependencyInjection\Compiler\PickerProviderPass;
use Contao\CoreBundle\DependencyInjection\Compiler\RegisterFragmentsPass;
use Contao\CoreBundle\DependencyInjection\Compiler\RegisterHookListenersPass;
use Contao\CoreBundle\DependencyInjection\Compiler\RegisterModelsPass;
use Contao\CoreBundle\DependencyInjection\Compiler\RegisterPagesPass;
use Contao\CoreBundle\DependencyInjection\Compiler\RegisterTwigExtensionsPass;
use Contao\CoreBundle\DependencyInjection\Compiler\RegisterVirtualFilesystemsPass;
use Contao\CoreBundle\DependencyInjection\Compiler\RewireTwigPathsPass;
use Contao\CoreBundle\DependencyInjection\Compiler\SearchIndexerPass;
use Contao\CoreBundle\DependencyInjection\Compiler\TaggedMigrationsPass;
use Contao\CoreBundle\DependencyInjection\Security\ContaoLoginFactory;
use Contao\CoreBundle\Event\ContaoCoreEvents;
use Contao\CoreBundle\Event\GenerateSymlinksEvent;
use Contao\CoreBundle\Event\MenuEvent;
use Contao\CoreBundle\Event\PreviewUrlConvertEvent;
use Contao\CoreBundle\Event\PreviewUrlCreateEvent;
use Contao\CoreBundle\Event\RobotsTxtEvent;
use Contao\CoreBundle\Event\SitemapEvent;
use Contao\CoreBundle\Event\SlugValidCharactersEvent;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\SecurityBundle\DependencyInjection\SecurityExtension;
use Symfony\Cmf\Component\Routing\DependencyInjection\Compiler\RegisterRouteEnhancersPass;
use Symfony\Component\Cache\DependencyInjection\CachePoolPass;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\EventDispatcher\DependencyInjection\AddEventAliasesPass;
use Symfony\Component\HttpFoundation\Request;

class ContaoCoreBundleTest extends TestCase
{
    #[RunInSeparateProcess]
    public function testAddsTheTurboStreamRequestFormatOnBoot(): void
    {
        $request = new Request();

        $this->assertNull($request->getMimeType('turbo_stream'));

        new ContaoCoreBundle()->boot();

        $this->assertSame('text/vnd.turbo-stream.html', $request->getMimeType('turbo_stream'));
    }

    public function testAddsTheCompilerPasses(): void
    {
        $passes = [
            AddEventAliasesPass::class,
            MakeServicesPublicPass::class,
            AddCrossEnvCachePass::class,
            AddAssetsPackagesPass::class,
            AddResourcesPathsPass::class,
            TaggedMigrationsPass::class,
            PickerProviderPass::class,
            RegisterPagesPass::class,
            RegisterFragmentsPass::class,
            RegisterFragmentsPass::class,
            SearchIndexerPass::class,
            DataContainerCallbackPass::class,
            RegisterHookListenersPass::class,
            CrawlerPass::class,
            AddCronJobsPass::class,
            AddAvailableTransportsPass::class,
            RegisterRouteEnhancersPass::class,
            RewireTwigPathsPass::class,
            AddNativeTransportFactoryPass::class,
            IntlInstalledLocalesAndCountriesPass::class,
            LoggerChannelPass::class,
            ConfigureFilesystemPass::class,
            RegisterVirtualFilesystemsPass::class,
            AddInsertTagsPass::class,
            AccessDecisionStrategyPass::class,
            RegisterTwigExtensionsPass::class,
            RegisterModelsPass::class,
        ];

        $security = $this->createMock(SecurityExtension::class);
        $security
            ->expects($this->once())
            ->method('addAuthenticatorFactory')
            ->with($this->callback(static fn ($param) => $param instanceof ContaoLoginFactory))
        ;

        $container = $this->createMock(ContainerBuilder::class);
        $container
            ->expects($this->exactly(\count($passes)))
            ->method('addCompilerPass')
            ->with($this->callback(
                function (CompilerPassInterface $pass) use ($passes): bool {
                    if ($pass instanceof AddEventAliasesPass) {
                        $eventAliases = [
                            GenerateSymlinksEvent::class => ContaoCoreEvents::GENERATE_SYMLINKS,
                            MenuEvent::class => ContaoCoreEvents::BACKEND_MENU_BUILD,
                            PreviewUrlCreateEvent::class => ContaoCoreEvents::PREVIEW_URL_CREATE,
                            PreviewUrlConvertEvent::class => ContaoCoreEvents::PREVIEW_URL_CONVERT,
                            RobotsTxtEvent::class => ContaoCoreEvents::ROBOTS_TXT,
                            SlugValidCharactersEvent::class => ContaoCoreEvents::SLUG_VALID_CHARACTERS,
                            SitemapEvent::class => ContaoCoreEvents::SITEMAP,
                        ];

                        $this->assertEquals(new AddEventAliasesPass($eventAliases), $pass);
                    }

                    $this->assertContains($pass::class, $passes);

                    return true;
                },
            ))
        ;
        $container
            ->expects($this->once())
            ->method('getExtension')
            ->with('security')
            ->willReturn($security)
        ;

        $bundle = new ContaoCoreBundle();
        $bundle->build($container);
    }

    public function testAddsCrossEnvCacheAfterSymfonyCachePoolPass(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.debug', false);
        $container->registerExtension(new SecurityExtension());

        new ContaoCoreBundle()->build($container);
        new FrameworkBundle()->build($container);

        $classes = array_map(static fn (CompilerPassInterface $pass): string => $pass::class, $container->getCompilerPassConfig()->getPasses());

        $this->assertGreaterThan(
            array_search(CachePoolPass::class, $classes, true),
            array_search(AddCrossEnvCachePass::class, $classes, true),
        );
    }

    public function testAddsFragmentsPassBeforeHooksPass(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new SecurityExtension());

        $bundle = new ContaoCoreBundle();
        $bundle->build($container);

        $classes = [];

        foreach ($container->getCompilerPassConfig()->getPasses() as $pass) {
            $reflection = new \ReflectionClass($pass);
            $classes[] = $reflection->getName();
        }

        $fragmentsPosition = array_search(RegisterFragmentsPass::class, $classes, true);
        $hookPosition = array_search(RegisterHookListenersPass::class, $classes, true);

        $this->assertTrue($fragmentsPosition < $hookPosition);
    }
}
