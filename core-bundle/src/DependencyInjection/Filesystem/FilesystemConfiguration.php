<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\DependencyInjection\Filesystem;

use Contao\CoreBundle\Asset\Package\VirtualFilesystemStoragePackage;
use Contao\CoreBundle\Filesystem\Dbafs\Dbafs;
use Contao\CoreBundle\Filesystem\Dbafs\Hashing\HashGenerator;
use Contao\CoreBundle\Filesystem\VirtualFilesystem;
use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;
use League\FlysystemBundle\DependencyInjection\FlysystemExtension;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Filesystem\Path;

/**
 * @experimental
 */
class FilesystemConfiguration
{
    public function __construct(private readonly ContainerBuilder $container)
    {
    }

    public function getContainer(): ContainerBuilder
    {
        return $this->container;
    }

    /**
     * Registers the canonical filesystem using its identity as the registry key.
     *
     * The identity "foo" creates the service "contao.filesystem.virtual.foo" and
     * enables autowiring via "VirtualFilesystemInterface $fooStorage".
     *
     * The prefix selects the root in the virtual hierarchy and defaults to the
     * identity. The readonly flag applies only to this service.
     */
    public function addVirtualFilesystem(string $identity, string|null $prefix = null, bool $readonly = false): Definition
    {
        return $this->registerVirtualFilesystem($identity, $prefix ?? $identity, $readonly, $identity);
    }

    /**
     * Creates a separate service with the same root and identity. The view does
     * not inherit decorators, permission checks or the readonly flag. By default
     * it allows writes if the underlying adapter permits them.
     */
    public function addVirtualFilesystemView(string $name, string $filesystem, bool $readonly = false): Definition
    {
        $source = $this->getVirtualFilesystem($filesystem);

        if (null === $source || null === $source['prefix'] || null === $source['identity']) {
            throw new InvalidConfigurationException(\sprintf('Cannot create a view of "%s" without a filesystem root and identity.', $filesystem));
        }

        return $this->registerVirtualFilesystem($name, $source['prefix'], $readonly, $source['identity']);
    }

    /**
     * Mounts a new Flysystem adapter to the virtual filesystem.
     *
     * The $adapter and $options can be set analogous to the configuration of the
     * Flysystem Symfony bundle. Alternatively, you can pass in an ID of an already
     * existing filesystem adapter service.
     *
     * @see https://github.com/thephpleague/flysystem-bundle#basic-usage
     *
     * The $mountPath must be a path relative to and inside the project root (e.g.
     * "files/foo" or "assets/images").
     *
     * If you do not provide a name, the ID/alias for the adapter service will be
     * derived from the mount path.
     */
    public function mountAdapter(string $adapterNameOrId, array $options, string $mountPath, string|null $name = null): self
    {
        $name ??= str_replace(['.', '/', '-'], '_', Container::underscore($mountPath));
        $contaoAdapterId = "contao.filesystem.adapter.$name";

        if ($this->container->has($adapterNameOrId)) {
            // Alias custom adapter service
            $this->container->setAlias($contaoAdapterId, $adapterNameOrId);
        } else {
            // Set default permissions
            $options['permissions'] ??= [
                'file' => ['public' => 0644, 'private' => 0600],
                'dir' => ['public' => 0755, 'private' => 0700],
            ];

            // Unfortunately, the adapter definition builders are hardcoded in the Flysytem
            // bundle class. By using reflection to call "createAdapterDefinition", we ensure
            // the passed $options are handled the same way the extension does.
            /** @phpstan-var ExtensionInterface $flysystemExtension */
            $flysystemExtension = $this->container->getExtension('flysystem');

            $adapterId = new \ReflectionMethod(FlysystemExtension::class, 'createAdapterDefinition')
                ->invoke($flysystemExtension, $this->container, $adapterNameOrId, "contao_vfs_$name", $options)
            ;

            if (null === $adapterId) {
                throw new InvalidConfigurationException(\sprintf('The Flysystem adapter for the type "%s" could not be created.', $adapterNameOrId));
            }

            $this->container
                ->setAlias($contaoAdapterId, $adapterId)
                ->setPublic(true)
            ;
        }

        $this->container
            ->getDefinition('contao.filesystem.mount_manager')
            ->addMethodCall('mount', [new Reference($contaoAdapterId), $mountPath])
        ;

        return $this;
    }

    /**
     * Shortcut method to mount a filesystem path to the virtual filesystem.
     *
     * If you want to use arbitrary adapters or options, please use mountAdapter() instead.
     *
     * The $mountPath must be a path relative to and inside the project root (e.g.
     * "files/foo" or "assets/images"); the $filesystemPath can either be absolute or
     * relative to the project root and may contain placeholders (%name%).
     *
     * If you do not set a name, the ID for the adapter service will be derived from
     * the mount path.
     */
    public function mountLocalAdapter(string $filesystemPath, string $mountPath, string|null $name = null): self
    {
        $path = Path::isAbsolute($filesystemPath)
            ? Path::canonicalize($filesystemPath)
            : Path::join('%kernel.project_dir%', $filesystemPath);

        $path = $this->container->getParameterBag()->resolveValue($path);

        $this->mountAdapter(
            'local',
            [
                'directory' => $path,
                'skip_links' => true,
            ],
            Path::normalize($mountPath),
            $name,
        );

        return $this;
    }

    /**
     * Registers a custom DBAFS on a canonical filesystem. Pass the filesystem's name
     * even if its root has a different path.
     *
     * This is advanced stuff. If you want to use the default implementation, please
     * use addDefaultDbafs() instead.
     */
    public function registerDbafs(Definition $dbafs, string $virtualFilesystemName): self
    {
        $filesystem = $this->getCanonicalFilesystem($virtualFilesystemName);

        $this->container
            ->getDefinition('contao.filesystem.dbafs_manager')
            ->addMethodCall('register', [$dbafs, $filesystem['prefix'], new Reference($filesystem['id'])])
        ;

        return $this;
    }

    /**
     * Registers a DBAFS service with the default implementation.
     *
     * If you want to fine-tune settings (e.g., adjust the bulk insert size or the
     * maximum file size), add method calls to the definition returned by this method.
     *
     * @return Definition the newly created definition
     */
    public function addDefaultDbafs(string $virtualFilesystemName, string $table, string $hashFunction = 'xxh128', bool $useLastModified = true): Definition
    {
        $virtualFilesystem = $this->getCanonicalFilesystem($virtualFilesystemName);

        // Add an individual hash generator
        $this->container->setDefinition(
            $hashGeneratorId = "contao.filesystem.hash_generator.$virtualFilesystemName",
            new Definition(HashGenerator::class, [$hashFunction, $useLastModified]),
        );

        // Add the DBAFS service
        $definition = new Definition(
            Dbafs::class,
            [new Reference($virtualFilesystem['id']), new Reference($hashGeneratorId), $table],
        );

        $definition->setFactory(new Reference('contao.filesystem.dbafs_factory'));
        $definition->addMethodCall('useLastModified', [$useLastModified]);
        $definition->addTag('kernel.reset', ['method' => 'reset']);

        $this->container->setDefinition("contao.filesystem.dbafs.$virtualFilesystemName", $definition);

        // Register the DBAFS in the DbafsManager using the same prefix as the associated
        // virtual filesystem
        $this->registerDbafs($definition, $virtualFilesystemName);

        return $definition;
    }

    /**
     * Adds an asset package service able to serve the given VFS. The asset package will be
     * registered under the package name "contao_vfs.<identifier>", where <identifier> is
     * the given $identifier if defined or the $virtualFilesystemName else.
     *
     * @return Definition the newly created definition
     */
    public function addAssetPackage(string $virtualFilesystemName, string|null $identifier = null): Definition
    {
        if (null === ($virtualFilesystem = $this->getVirtualFilesystem($virtualFilesystemName))) {
            throw new InvalidConfigurationException(\sprintf('A virtual filesystem with the name "%s" does not exist.', $virtualFilesystemName));
        }

        // Add the storage package service
        $definition = new Definition(
            VirtualFilesystemStoragePackage::class,
            [new Reference($virtualFilesystem['id'])],
        );

        $identifier ??= $virtualFilesystemName;

        $definition->addTag('assets.package', ['package' => "contao_vfs.$identifier"]);

        $this->container->setDefinition("contao.assets.package.vfs.$identifier", $definition);

        return $definition;
    }

    /**
     * @return array{id: string, prefix: string, identity: string|null}
     */
    private function getCanonicalFilesystem(string $name): array
    {
        $filesystem = $this->getVirtualFilesystem($name);

        if (null === $filesystem || null === $filesystem['prefix']) {
            throw new InvalidConfigurationException(\sprintf('A virtual filesystem with the name "%s" does not exist.', $name));
        }

        if (null !== $filesystem['identity'] && $filesystem['identity'] !== $name) {
            throw new InvalidConfigurationException(\sprintf('Register the DBAFS on the canonical filesystem "%s" instead of the view "%s".', $filesystem['identity'], $name));
        }

        return $filesystem;
    }

    private function registerVirtualFilesystem(string $name, string $prefix, bool $readonly, string $identity): Definition
    {
        if ('' === $name || str_contains($name, '/')) {
            throw new InvalidConfigurationException(\sprintf('The virtual filesystem name "%s" must be non-empty and must not contain "/".', $name));
        }

        if (null !== $this->getVirtualFilesystem($name)) {
            throw new InvalidConfigurationException(\sprintf('A virtual filesystem with the name "%s" is already defined.', $name));
        }

        $definition = new Definition(VirtualFilesystem::class, [$prefix, $readonly]);
        $definition->setFactory(new Reference('contao.filesystem.virtual_factory'));

        $definition->addTag('contao.virtual_filesystem', ['name' => $name, 'prefix' => $prefix, 'identity' => $identity]);

        $aliasName = lcfirst(Container::camelize($name));

        $this->container->setDefinition($id = "contao.filesystem.virtual.$name", $definition);
        $this->container->registerAliasForArgument($id, VirtualFilesystemInterface::class, "{$aliasName}Storage");

        return $definition;
    }

    /**
     * @return array{id: string, prefix: string|null, identity: string|null}|null
     */
    private function getVirtualFilesystem(string $name): array|null
    {
        foreach ($this->container->findTaggedServiceIds('contao.virtual_filesystem') as $id => $tags) {
            foreach ($tags as $tag) {
                if (($tag['name'] ?? null) === $name) {
                    return ['id' => $id, 'prefix' => $tag['prefix'] ?? null, 'identity' => $tag['identity'] ?? null];
                }
            }
        }

        return null;
    }
}
