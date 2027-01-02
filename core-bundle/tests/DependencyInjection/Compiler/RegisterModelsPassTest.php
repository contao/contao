<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\DependencyInjection\Compiler;

use Contao\CoreBundle\DependencyInjection\Compiler\AddResourcesPathsPass;
use Contao\CoreBundle\DependencyInjection\Compiler\RegisterModelsPass;
use Contao\CoreBundle\Fixtures\AsModel\App\contao\models\AppLegacyModel;
use Contao\CoreBundle\Fixtures\AsModel\App\src\Model\AppModel;
use Contao\CoreBundle\Fixtures\AsModel\BarBundle\BarBundle;
use Contao\CoreBundle\Fixtures\AsModel\BarBundle\Model\SharedModel;
use Contao\CoreBundle\Fixtures\AsModel\FooBundle\FooBundle;
use Contao\CoreBundle\Fixtures\AsModel\FooBundle\Model\FooModel;
use Contao\CoreBundle\Fixtures\AsModel\FooBundle\Model\Nested\NestedModel;
use Contao\CoreBundle\Fixtures\AsModel\FooBundle\Resources\contao\models\LegacyModel;
use Contao\CoreBundle\Fixtures\AsModel\InvalidBundle\InvalidBundle;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Tests\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidDefinitionException;
use Symfony\Component\Config\Resource\DirectoryResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\Filesystem\Path;

class RegisterModelsPassTest extends TestCase
{
    public function testRegistersTheModels(): void
    {
        $container = $this->getContainer([new FooBundle(), new BarBundle()]);

        new RegisterModelsPass()->process($container);

        $methodCalls = $container->getDefinition('contao.framework')->getMethodCalls();

        $this->assertCount(1, $methodCalls);
        $this->assertSame('setModels', $methodCalls[0][0]);

        $this->assertSame(
            [
                'tl_app' => AppModel::class,
                'tl_foo' => FooModel::class,
                'tl_nested' => NestedModel::class,
                'tl_shared' => SharedModel::class,
                'tl_legacy' => LegacyModel::class,
                'tl_app_legacy' => AppLegacyModel::class,
            ],
            $methodCalls[0][1][0],
        );
    }

    public function testDoesNotRegisterTheModelsAsServices(): void
    {
        $container = $this->getContainer([new FooBundle()]);

        new RegisterModelsPass()->process($container);

        $this->assertSame(['service_container', 'contao.framework'], array_keys($container->getDefinitions()));
    }

    public function testTracksTheModelDirectories(): void
    {
        $container = $this->getContainer([new FooBundle()]);

        new RegisterModelsPass()->process($container);

        $directories = array_map(
            static fn (DirectoryResource $resource) => Path::normalize($resource->getResource()),
            array_filter($container->getResources(), static fn ($resource) => $resource instanceof DirectoryResource),
        );

        $this->assertContains(Path::canonicalize(__DIR__.'/../../Fixtures/src/AsModel/FooBundle/Model'), $directories);
        $this->assertContains(Path::canonicalize(__DIR__.'/../../Fixtures/src/AsModel/App/src/Model'), $directories);
    }

    public function testFailsIfTheClassIsNotAModel(): void
    {
        $container = $this->getContainer([new InvalidBundle()]);

        $this->expectException(InvalidDefinitionException::class);
        $this->expectExceptionMessage('does not extend "Contao\Model"');

        new RegisterModelsPass()->process($container);
    }

    public function testDoesNothingIfThereIsNoFramework(): void
    {
        $container = new ContainerBuilder();

        new RegisterModelsPass()->process($container);

        $this->assertSame(['service_container'], array_keys($container->getDefinitions()));
    }

    private function getContainer(array $bundles): ContainerBuilder
    {
        $names = [];
        $metadata = [];

        foreach ($bundles as $bundle) {
            $names[$bundle->getName()] = $bundle::class;
            $metadata[$bundle->getName()] = ['path' => $bundle->getPath()];
        }

        $container = new ContainerBuilder();
        $container->setParameter('kernel.project_dir', Path::canonicalize(__DIR__.'/../../Fixtures/src/AsModel/App'));
        $container->setParameter('kernel.bundles', $names);
        $container->setParameter('kernel.bundles_metadata', $metadata);
        $container->setDefinition('contao.framework', new Definition(ContaoFramework::class));

        new AddResourcesPathsPass()->process($container);

        return $container;
    }
}
