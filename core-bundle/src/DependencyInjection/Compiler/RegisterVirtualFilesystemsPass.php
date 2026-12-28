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

use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\ServiceClosureArgument;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

class RegisterVirtualFilesystemsPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        $filesystems = [];
        $initialized = [];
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

                // Reverse lookup must also recognize directly injected services without
                // constructing all the other registered views.
                $initialized[$name] = new Reference($serviceId, ContainerBuilder::IGNORE_ON_UNINITIALIZED_REFERENCE);
                $metadata[$name] = $attributes;
            }
        }

        foreach ($container->findTaggedServiceIds('contao.filesystem.dbafs_metadata_mapper') as $serviceId => $tags) {
            foreach ($tags as $attributes) {
                $name = $container->getParameterBag()->resolveValue($attributes['dbafs'] ?? null);

                if (!\is_string($name) || '' === $name || !$container->hasDefinition("contao.filesystem.dbafs.$name")) {
                    throw new InvalidConfigurationException(\sprintf('The metadata mapper "%s" must reference an existing DBAFS via the "dbafs" tag attribute.', $serviceId));
                }

                $container->getDefinition("contao.filesystem.dbafs.$name")->addMethodCall('addMetadataMapper', [new Reference($serviceId)]);
            }
        }

        $validators = [];

        foreach ($container->findTaggedServiceIds('contao.filesystem.metadata_validator') as $serviceId => $tags) {
            foreach ($tags as $attributes) {
                $name = $container->getParameterBag()->resolveValue($attributes['filesystem'] ?? null);

                if (
                    !\is_string($name)
                    || !isset($filesystems[$name])
                    || $container->getParameterBag()->resolveValue($metadata[$name]['identity'] ?? $name) !== $name
                ) {
                    throw new InvalidConfigurationException(\sprintf('The metadata validator "%s" must reference a canonical filesystem via the "filesystem" tag attribute.', $serviceId));
                }

                $validators[$name][] = new ServiceClosureArgument(new Reference($serviceId));
            }
        }

        if ($validators) {
            $container->getDefinition('contao.filesystem.composite_metadata_validator')->setArgument(0, $validators);
        }

        $container->getDefinition('contao.filesystem.virtual_registry')->setArguments([
            ServiceLocatorTagPass::register($container, $filesystems),
            $metadata,
            ServiceLocatorTagPass::register($container, $initialized),
        ]);
    }
}
