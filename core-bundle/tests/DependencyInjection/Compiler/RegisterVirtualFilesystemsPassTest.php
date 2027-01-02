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

use Contao\CoreBundle\DependencyInjection\Compiler\RegisterVirtualFilesystemsPass;
use Contao\CoreBundle\DependencyInjection\Filesystem\FilesystemConfiguration;
use Contao\CoreBundle\File\MetadataLocaleProvider;
use Contao\CoreBundle\Filesystem\CompositeMetadataValidator;
use Contao\CoreBundle\Filesystem\Dbafs\Dbafs;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsFactory;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsManager;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataChangeSet;
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Filesystem\MetadataValidatorInterface;
use Contao\CoreBundle\Filesystem\MountManager;
use Contao\CoreBundle\Filesystem\Reference\PathReference;
use Contao\CoreBundle\Filesystem\VirtualFilesystem;
use Contao\CoreBundle\Filesystem\VirtualFilesystemFactory;
use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;
use Contao\CoreBundle\Filesystem\VirtualFilesystemRegistry;
use Contao\CoreBundle\Routing\PageFinder;
use Contao\CoreBundle\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\ConstraintViolationList;

class RegisterVirtualFilesystemsPassTest extends TestCase
{
    public function testRegistersMapperOnSelectedDbafs(): void
    {
        $container = new ContainerBuilder();
        $container->register('contao.filesystem.virtual_registry', VirtualFilesystemRegistry::class);
        $container->register('contao.filesystem.dbafs_manager', DbafsManager::class);

        $config = new FilesystemConfiguration($container);
        $config->addVirtualFilesystem('photos', 'files/photos');

        $dbafs = $config->addDefaultDbafs('photos', 'tl_photos');
        $container->register('photo_mapper')->addTag('contao.filesystem.dbafs_metadata_mapper', ['dbafs' => 'photos']);

        new RegisterVirtualFilesystemsPass()->process($container);

        $this->assertContainsEquals(['addMetadataMapper', [new Reference('photo_mapper')]], $dbafs->getMethodCalls());
    }

    public function testRejectsMapperForUnknownDbafs(): void
    {
        $container = new ContainerBuilder();
        $container->register('photo_mapper')->addTag('contao.filesystem.dbafs_metadata_mapper', ['dbafs' => 'unknown']);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('The metadata mapper "photo_mapper" must reference an existing DBAFS');

        new RegisterVirtualFilesystemsPass()->process($container);
    }

    public function testRegistersLazyValidatorsByFilesystemIdentity(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('identity', 'photos');
        $container->register('contao.filesystem.virtual_registry', VirtualFilesystemRegistry::class);
        $container->register('contao.filesystem.composite_metadata_validator', CompositeMetadataValidator::class)->setPublic(true);

        foreach (['files' => 'uploads', 'photos' => 'uploads/photos'] as $name => $prefix) {
            $container->register($name, VirtualFilesystemInterface::class)
                ->setSynthetic(true)
                ->setPublic(true)
                ->addTag('contao.virtual_filesystem', ['name' => $name, 'prefix' => $prefix])
            ;
        }

        foreach (['unused' => 'files', 'first' => '%identity%', 'second' => 'photos'] as $id => $identity) {
            $container->register($id, MetadataValidatorInterface::class)
                ->setSynthetic(true)
                ->setPublic(true)
                ->addTag('contao.filesystem.metadata_validator', ['filesystem' => $identity])
            ;
        }

        $container->addCompilerPass(new RegisterVirtualFilesystemsPass());
        $container->compile();

        $path = new PathReference('photos', 'a.jpg');
        $changes = new MetadataChangeSet(new ExtraMetadata(), new ExtraMetadata(['title' => 'Munich']));

        foreach (['first', 'second'] as $id) {
            $validator = $this->createMock(MetadataValidatorInterface::class);
            $validator
                ->expects($this->once())
                ->method('validate')
                ->with($this->identicalTo($path), $this->identicalTo($changes))
                ->willReturn(new ConstraintViolationList())
            ;

            $container->set($id, $validator);
        }

        $container->get('contao.filesystem.composite_metadata_validator')->validate($path, $changes);
    }

    #[DataProvider('provideInvalidValidatorTargets')]
    public function testRejectsInvalidValidatorTargets(array $attributes): void
    {
        $container = new ContainerBuilder();
        $container->register('contao.filesystem.virtual_registry', VirtualFilesystemRegistry::class);
        $container->register('contao.filesystem.composite_metadata_validator', CompositeMetadataValidator::class);

        $config = new FilesystemConfiguration($container);
        $config->addVirtualFilesystem('files');
        $config->addVirtualFilesystemView('files#readonly', 'files', readonly: true);

        $container->register('validator')->addTag('contao.filesystem.metadata_validator', $attributes);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('The metadata validator "validator" must reference a canonical filesystem');

        new RegisterVirtualFilesystemsPass()->process($container);
    }

    public static function provideInvalidValidatorTargets(): iterable
    {
        yield 'missing' => [[]];
        yield 'unknown' => [['filesystem' => 'unknown']];
        yield 'view' => [['filesystem' => 'files#readonly']];
    }

    #[DataProvider('provideEntryPoints')]
    public function testResolvesTheCanonicalFilesystemRegardlessOfInitializationOrder(string $firstService): void
    {
        $container = new ContainerBuilder();
        $container->register('contao.filesystem.virtual_registry', VirtualFilesystemRegistry::class);
        $container->register('contao.filesystem.dbafs_manager', DbafsManager::class)
            ->setArguments([new Definition(EventDispatcher::class), new Reference('contao.filesystem.virtual_registry'), new Definition(CompositeMetadataValidator::class)])
            ->setPublic(true)
        ;
        $container->register('contao.filesystem.virtual_factory', VirtualFilesystemFactory::class)
            ->setArguments([new Reference('mounts'), new Reference('contao.filesystem.dbafs_manager'), new Reference('locales')])
        ;

        $container->register('mounts', MountManager::class)->setSynthetic(true)->setPublic(true);
        $container->register('locales', MetadataLocaleProvider::class)->setSynthetic(true)->setPublic(true);
        $container->register('contao.filesystem.dbafs_factory', DbafsFactory::class)->setSynthetic(true)->setPublic(true);

        $config = new FilesystemConfiguration($container);
        $config->addVirtualFilesystem('photos', 'uploads/photos')->setPublic(true);
        $config->addDefaultDbafs('photos', 'tl_photos');

        $container->addCompilerPass(new RegisterVirtualFilesystemsPass());
        $container->compile();

        $uuid = Uuid::v4();

        $dbafs = $this->createStub(Dbafs::class);
        $dbafs
            ->method('getPathFromUuid')
            ->willReturn('zebra.jpg')
        ;

        $factory = $this->createStub(DbafsFactory::class);
        $factory
            ->method('__invoke')
            ->willReturn($dbafs)
        ;

        $container->set('contao.filesystem.dbafs_factory', $factory);
        $container->set('mounts', $this->createStub(MountManager::class));
        $container->set('locales', new MetadataLocaleProvider($this->createStub(PageFinder::class)));

        $container->get($firstService);

        $manager = $container->get('contao.filesystem.dbafs_manager');

        $this->assertSame($container->get('contao.filesystem.virtual.photos'), $manager->getFilesystem($uuid));
    }

    public static function provideEntryPoints(): iterable
    {
        yield 'filesystem first' => ['contao.filesystem.virtual.photos'];
        yield 'manager first' => ['contao.filesystem.dbafs_manager'];
    }

    public function testRegistersPrivateFactoryServices(): void
    {
        $container = new ContainerBuilder();
        $container->register('contao.filesystem.virtual_registry', VirtualFilesystemRegistry::class)->setPublic(true);
        $container->register('contao.filesystem.virtual_factory', VirtualFilesystemFactory::class)
            ->setArguments([
                new Reference('contao.filesystem.mount_manager'),
                new Reference('contao.filesystem.dbafs_manager'),
                new Reference('contao.file.metadata_locale_provider'),
            ])
        ;

        $container->register('contao.filesystem.mount_manager', MountManager::class)->setSynthetic(true)->setPublic(true);
        $container->register('contao.filesystem.dbafs_manager', DbafsManager::class)->setSynthetic(true)->setPublic(true);
        $container->register('contao.file.metadata_locale_provider', MetadataLocaleProvider::class)->setSynthetic(true)->setPublic(true);

        $config = new FilesystemConfiguration($container);
        $config->addVirtualFilesystem('files', 'uploads');
        $config->addVirtualFilesystem('backups')->setPublic(true);
        $config->addVirtualFilesystem('direct')->setPublic(true);
        $config->addVirtualFilesystemView('files#readonly', 'files', readonly: true);

        $container->addCompilerPass(new RegisterVirtualFilesystemsPass());
        $container->compile();

        $registry = $container->get('contao.filesystem.virtual_registry');

        $this->assertInstanceOf(VirtualFilesystemRegistry::class, $registry);
        $this->assertSame(['files', 'files#readonly'], array_keys($registry->findByTags(['identity' => 'files'])));
        $this->assertSame(['prefix' => 'backups', 'identity' => 'backups'], $registry->getTags('backups'));
        $this->assertFalse($container->initialized('contao.filesystem.virtual_factory'));

        $container->set('contao.filesystem.mount_manager', $this->createStub(MountManager::class));
        $container->set('contao.filesystem.dbafs_manager', $this->createStub(DbafsManager::class));
        $container->set('contao.file.metadata_locale_provider', new MetadataLocaleProvider($this->createStub(PageFinder::class)));

        $this->assertSame('direct', $registry->getIdentity($container->get('contao.filesystem.virtual.direct')));
        $this->assertSame('direct', $registry->getName($container->get('contao.filesystem.virtual.direct')));
        $this->assertNotNull($registry->getNameHash($container->get('contao.filesystem.virtual.direct')));
        $this->assertFalse($container->initialized('contao.filesystem.virtual.backups'));

        $files = $registry->get('files');
        $readonlyFiles = $registry->get('files#readonly');

        $hash = $registry->getNameHash($readonlyFiles);
        $this->assertNotNull($hash);
        $this->assertSame($readonlyFiles, $registry->getByNameHash($hash));
        $this->assertFalse($container->initialized('contao.filesystem.virtual.backups'));
        $this->assertInstanceOf(VirtualFilesystem::class, $files);
        $this->assertInstanceOf(VirtualFilesystem::class, $readonlyFiles);
        $this->assertSame('uploads', $registry->getTags('files')['prefix']);
        $this->assertSame('uploads', $registry->getTags('files#readonly')['prefix']);
        $this->assertSame('files', $registry->getIdentity($files));
        $this->assertSame('files', $registry->getIdentity($readonlyFiles));
        $this->assertFalse($files->isReadOnly());
        $this->assertTrue($readonlyFiles->isReadOnly());
        $this->assertSame($files, $registry->get('files'));
    }

    public function testCompilesRegistryWithLazyServicesAndCompleteMetadata(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('vfs_name', 'files');
        $container->setParameter('vfs_path', '/files');
        $container->register('contao.filesystem.virtual_registry', VirtualFilesystemRegistry::class)->setPublic(true);
        $container->addCompilerPass(new RegisterVirtualFilesystemsPass());

        $files = new Definition(VirtualFilesystemInterface::class)
            ->setSynthetic(true)
            ->setPublic(true)
            ->addTag('contao.virtual_filesystem', ['name' => '%vfs_name%', 'prefix' => 'files', 'api_exposure' => true, 'api_path' => '%vfs_path%', 'label' => '%%files%%'])
        ;

        $container->setDefinition('files', $files);
        $container->setDefinition('backups', new Definition(VirtualFilesystemInterface::class)->setSynthetic(true)->setPublic(true)->addTag('contao.virtual_filesystem', ['name' => 'backups']));
        $container->compile();

        $registry = $container->get('contao.filesystem.virtual_registry');

        $this->assertInstanceOf(VirtualFilesystemRegistry::class, $registry);
        $this->assertSame(['files' => ['prefix' => 'files', 'api_exposure' => true, 'api_path' => '/files', 'label' => '%files%']], $registry->findByTags(['api_exposure' => true]));
        $this->assertSame([], $registry->getTags('backups'));
        $this->assertFalse($container->initialized('files'));

        $filesystem = $this->createStub(VirtualFilesystemInterface::class);
        $container->set('files', $filesystem);

        $this->assertSame($filesystem, $registry->get('files'));
    }

    #[DataProvider('provideInvalidNames')]
    public function testRejectsInvalidIdentifiers(array $attributes): void
    {
        $container = new ContainerBuilder();
        $container->register('contao.filesystem.virtual_registry', VirtualFilesystemRegistry::class);
        $container->register('invalid', VirtualFilesystemInterface::class)->addTag('contao.virtual_filesystem', $attributes);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('must have a non-empty string name without "/"');

        new RegisterVirtualFilesystemsPass()->process($container);
    }

    public static function provideInvalidNames(): iterable
    {
        yield 'missing' => [[]];
        yield 'empty' => [['name' => '']];
        yield 'slash' => [['name' => 'files/images']];
        yield 'integer' => [['name' => 123]];
    }

    #[DataProvider('provideDuplicateServices')]
    public function testRejectsDuplicateIdentifiers(bool $sameService): void
    {
        $container = new ContainerBuilder();
        $container->register('contao.filesystem.virtual_registry', VirtualFilesystemRegistry::class);

        $definition = $container->register('first', VirtualFilesystemInterface::class);
        $definition->addTag('contao.virtual_filesystem', ['name' => 'files']);

        if (!$sameService) {
            $definition = $container->register('second', VirtualFilesystemInterface::class);
        }

        $definition->addTag('contao.virtual_filesystem', ['name' => 'files']);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('A virtual filesystem with the name "files" is already defined.');

        new RegisterVirtualFilesystemsPass()->process($container);
    }

    public static function provideDuplicateServices(): iterable
    {
        yield 'same service' => [true];
        yield 'different services' => [false];
    }

    public function testRegistersEmptyRegistry(): void
    {
        $container = new ContainerBuilder();
        $container->register('contao.filesystem.virtual_registry', VirtualFilesystemRegistry::class)->setPublic(true);
        $container->addCompilerPass(new RegisterVirtualFilesystemsPass());
        $container->compile();

        $this->assertSame([], $container->get('contao.filesystem.virtual_registry')->findByTags());
    }
}
