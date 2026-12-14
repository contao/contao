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

use Contao\CoreBundle\Filesystem\CompositeMetadataValidator;
use Contao\CoreBundle\Filesystem\VirtualFilesystem;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\AbstractArgument;
use Symfony\Component\DependencyInjection\Argument\ServiceClosureArgument;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Filesystem\Path;

class RegisterVirtualFilesystemsPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        $filesystems = [];
        $metadata = [];

        foreach ($container->findTaggedServiceIds('contao.virtual_filesystem') as $serviceId => $tags) {
            foreach ($tags as $attributes) {
                $name = $container->getParameterBag()->resolveValue($attributes['name'] ?? null);

                if (!\is_string($name) || '' === $name || str_contains($name, '/')) {
                    throw new InvalidConfigurationException(\sprintf('The virtual filesystem service "%s" must have a non-empty string name without "/".', $serviceId));
                }

                if (isset($filesystems[$name])) {
                    throw new InvalidConfigurationException(\sprintf('A virtual filesystem with the name "%s" is already defined.', $name));
                }

                unset($attributes['name']);

                $filesystems[$name] = new Reference($serviceId);
                $metadata[$name] = $attributes;
            }
        }

        $container->getDefinition('contao.filesystem.virtual_registry')->setArguments([
            '$filesystems' => ServiceLocatorTagPass::register($container, $filesystems),
            '$tags' => $metadata,
        ]);

        $this->registerMetadataValidators($container, $filesystems, $metadata);
    }

    private function registerMetadataValidators(ContainerBuilder $container, array $filesystems, array $metadata): void
    {
        $validators = [];

        foreach ($container->findTaggedServiceIds('contao.filesystem.metadata_validator') as $serviceId => $tags) {
            foreach ($tags as $attributes) {
                $name = $container->getParameterBag()->resolveValue($attributes['filesystem'] ?? null);

                if (!\is_string($name) || !isset($metadata[$name]['prefix'])) {
                    throw new InvalidConfigurationException(\sprintf('The metadata validator "%s" must reference a registered virtual filesystem with a path prefix.', $serviceId));
                }

                $prefix = $container->getParameterBag()->resolveValue($metadata[$name]['prefix']);
                $validators[$prefix][$serviceId] = new ServiceClosureArgument(new Reference($serviceId));
            }
        }

        foreach ($filesystems as $name => $filesystem) {
            $definition = $container->getDefinition((string) $filesystem);

            if (!isset($metadata[$name]['prefix'])) {
                continue;
            }

            $prefix = $container->getParameterBag()->resolveValue($metadata[$name]['prefix']);
            $validator = $this->getValidatorForPrefix($prefix, $validators);

            // MetaWizard must use the same validator as the files VFS
            if ('files' === $name && $container->hasDefinition('contao.filesystem.meta_wizard_validator')) {
                $container->getDefinition('contao.filesystem.meta_wizard_validator')->setArguments(['$validator' => $validator]);
            }

            if (VirtualFilesystem::class === $definition->getClass() && ($definition->getArguments()['$metadataValidator'] ?? null) instanceof AbstractArgument) {
                $definition->replaceArgument('$metadataValidator', $validator);
            }
        }
    }

    private function getValidatorForPrefix(string $prefix, array $validators): Definition|Reference
    {
        $matching = [];
        $services = [];
        $coversPrefix = false;

        foreach ($validators as $base => $group) {
            if (Path::isBasePath("/$base", "/$prefix")) {
                $coversPrefix = true;
            } elseif (!Path::isBasePath("/$prefix", "/$base")) {
                continue;
            }

            $matching[$base] = $group;
            $services += $group;
        }

        // A single validator scoped to a subdirectory still needs path matching
        if ($coversPrefix && 1 === \count($services)) {
            return new Reference((string) array_key_first($services));
        }

        return new Definition(CompositeMetadataValidator::class, ['$validators' => $matching]);
    }
}
