<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\DependencyInjection\Compiler;

use Contao\CoreBundle\DependencyInjection\Attribute\AsModel;
use Contao\Model;
use PhpParser\Error;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use Symfony\Component\Config\Definition\Exception\InvalidDefinitionException;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;

/**
 * @internal
 */
class RegisterModelsPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('contao.framework')) {
            return;
        }

        $models = [];

        foreach ($this->getModelPaths($container) as $path) {
            if (!$container->fileExists($path, '/\.php$/')) {
                continue;
            }

            foreach (Finder::create()->files()->in($path)->name('*.php')->contains('AsModel')->sortByName() as $file) {
                foreach ($this->getClasses($file) as $class) {
                    $reflection = $container->getReflectionClass($class, false);

                    if (!$reflection || $reflection->isAbstract() || !$attributes = $reflection->getAttributes(AsModel::class)) {
                        continue;
                    }

                    if (!$reflection->isSubclassOf(Model::class)) {
                        throw new InvalidDefinitionException(\sprintf('The class "%s" has the #[AsModel] attribute but does not extend "%s".', $class, Model::class));
                    }

                    $models[$attributes[0]->newInstance()->table] = $class;
                }
            }
        }

        $container->getDefinition('contao.framework')->addMethodCall('setModels', [$models]);
    }

    /**
     * @return list<string>
     */
    private function getModelPaths(ContainerBuilder $container): array
    {
        $paths = [];

        $projectDir = $container->getParameter('kernel.project_dir');
        $resourcesPaths = $container->getParameter('contao.resources_paths');

        foreach ($container->getParameter('kernel.bundles') as $name => $class) {
            $paths[] = Path::join(\dirname(new \ReflectionClass($class)->getFileName()), 'Model');

            if (isset($resourcesPaths[$name])) {
                $paths[] = Path::join($resourcesPaths[$name], 'models');
            }
        }

        $paths[] = Path::join($projectDir, 'src/Model');
        $paths[] = Path::join($projectDir, 'contao/models');

        return $paths;
    }

    /**
     * @return list<string>
     */
    private function getClasses(SplFileInfo $file): array
    {
        try {
            $ast = new ParserFactory()
                ->createForHostVersion()
                ->parse($file->getContents())
            ;
        } catch (Error $e) {
            throw new InvalidDefinitionException(\sprintf('Unable to parse "%s": %s', $file->getPathname(), $e->getMessage()), 0, $e);
        }

        $classes = [];

        foreach (new NodeFinder()->findInstanceOf(new NodeTraverser(new NameResolver())->traverse($ast), Class_::class) as $class) {
            if ($class->name) {
                $classes[] = $class->namespacedName->toString();
            }
        }

        return $classes;
    }
}
