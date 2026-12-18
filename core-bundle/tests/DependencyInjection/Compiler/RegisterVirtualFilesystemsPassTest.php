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
use Contao\CoreBundle\Filesystem\CompositeMetadataValidator;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsManager;
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Filesystem\InvalidMetadataException;
use Contao\CoreBundle\Filesystem\MetadataUpdate;
use Contao\CoreBundle\Filesystem\MetadataValidatorInterface;
use Contao\CoreBundle\Filesystem\MetaWizardValidator;
use Contao\CoreBundle\Filesystem\MountManager;
use Contao\CoreBundle\Filesystem\VirtualFilesystem;
use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;
use Contao\CoreBundle\Filesystem\VirtualFilesystemRegistry;
use Contao\CoreBundle\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\AbstractArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

class RegisterVirtualFilesystemsPassTest extends TestCase
{
    public function testRegistersPrivateVirtualFilesystems(): void
    {
        $container = $this->createContainerWithMetaWizard();
        $container->register('contao.filesystem.virtual_registry', VirtualFilesystemRegistry::class)->setPublic(true);
        $container->register('contao.filesystem.mount_manager', MountManager::class)->setSynthetic(true)->setPublic(true);
        $container->register('contao.filesystem.dbafs_manager', DbafsManager::class)->setSynthetic(true)->setPublic(true);

        $config = new FilesystemConfiguration($container);
        $config->addVirtualFilesystem('files', 'files');
        $config->addVirtualFilesystem('backups', 'backups');
        $config->addVirtualFilesystem('files#readonly', 'files', true);

        $container->addCompilerPass(new RegisterVirtualFilesystemsPass());
        $container->compile();

        $registry = $container->get('contao.filesystem.virtual_registry');

        $this->assertInstanceOf(VirtualFilesystemRegistry::class, $registry);
        $this->assertSame(['files' => ['prefix' => 'files'], 'backups' => ['prefix' => 'backups'], 'files#readonly' => ['prefix' => 'files']], $registry->findByTags());

        $container->set('contao.filesystem.mount_manager', $this->createStub(MountManager::class));
        $container->set('contao.filesystem.dbafs_manager', $this->createStub(DbafsManager::class));

        $files = $registry->get('files');
        $readonlyFiles = $registry->get('files#readonly');

        $this->assertInstanceOf(VirtualFilesystem::class, $files);
        $this->assertInstanceOf(VirtualFilesystem::class, $readonlyFiles);
        $this->assertSame('files', $files->getPrefix());
        $this->assertFalse($files->isReadOnly());
        $this->assertTrue($readonlyFiles->isReadOnly());
        $this->assertSame($files, $registry->get('files'));
    }

    public function testSelectsValidatorsAtCompileTime(): void
    {
        $container = $this->createContainerWithMetaWizard();
        $container->setParameter('upload_path', 'uploads');
        $container->register('contao.filesystem.virtual_registry', VirtualFilesystemRegistry::class);

        $config = new FilesystemConfiguration($container);
        $parent = $config->addVirtualFilesystem('files', '%upload_path%');
        $images = $config->addVirtualFilesystem('images', 'uploads/images');
        $nested = $config->addVirtualFilesystem('nested', 'uploads/images/sub');
        $other = $config->addVirtualFilesystem('other', 'uploads/images-other');

        $container->register('validator', MetadataValidatorInterface::class)
            ->addTag('contao.filesystem.metadata_validator', ['filesystem' => 'images'])
            ->addTag('contao.filesystem.metadata_validator', ['filesystem' => 'nested'])
        ;

        new RegisterVirtualFilesystemsPass()->process($container);

        $this->assertSame('validator', (string) $images->getArgument('$metadataValidator'));
        $this->assertSame('validator', (string) $nested->getArgument('$metadataValidator'));

        $composite = $parent->getArgument('$metadataValidator');
        $this->assertInstanceOf(Definition::class, $composite);
        $this->assertFalse($composite->isPublic());
        $this->assertSame($composite, $container->getDefinition('contao.filesystem.meta_wizard_validator')->getArgument('$validator'));
        $this->assertSame(CompositeMetadataValidator::class, $composite->getClass());
        $this->assertSame(['uploads/images', 'uploads/images/sub'], array_keys($composite->getArgument('$validators')));

        $empty = $other->getArgument('$metadataValidator');
        $this->assertInstanceOf(Definition::class, $empty);
        $this->assertSame(CompositeMetadataValidator::class, $empty->getClass());
        $this->assertSame([], $empty->getArgument('$validators'));
    }

    public function testWiresTheWidgetValidatorForACustomFilesImplementation(): void
    {
        $container = $this->createContainerWithMetaWizard();
        $container->register('contao.filesystem.virtual_registry', VirtualFilesystemRegistry::class);
        $container->register('validator', MetadataValidatorInterface::class)
            ->setSynthetic(true)
            ->setPublic(true)
            ->addTag('contao.filesystem.metadata_validator', ['filesystem' => 'files'])
        ;
        $container->register('custom_files', VirtualFilesystemInterface::class)
            ->setSynthetic(true)
            ->setPublic(true)
            ->addTag('contao.virtual_filesystem', ['name' => 'files', 'prefix' => 'uploads'])
        ;

        $container->addCompilerPass(new RegisterVirtualFilesystemsPass());
        $container->compile();

        $validator = $this->createMock(MetadataValidatorInterface::class);
        $validator
            ->expects($this->once())
            ->method('validate')
            ->willReturn(new ConstraintViolationList())
        ;

        $container->set('validator', $validator);

        $widgetValidator = $container->get('contao.filesystem.meta_wizard_validator');
        $this->assertInstanceOf(MetaWizardValidator::class, $widgetValidator);

        $widgetValidator->validate('uploads/photo.jpg', [], []);
    }

    public function testSubdirectoryValidatorOnlyRunsInsideItsDirectory(): void
    {
        $container = $this->createContainerWithMetaWizard();
        $container->register('contao.filesystem.virtual_registry', VirtualFilesystemRegistry::class);
        $container->register('contao.filesystem.mount_manager', MountManager::class)->setSynthetic(true)->setPublic(true);
        $container->register('contao.filesystem.dbafs_manager', DbafsManager::class)->setSynthetic(true)->setPublic(true);
        $container->register('validator', MetadataValidatorInterface::class)
            ->setSynthetic(true)
            ->setPublic(true)
            ->addTag('contao.filesystem.metadata_validator', ['filesystem' => 'images'])
        ;

        $config = new FilesystemConfiguration($container);
        $config->addVirtualFilesystem('files', 'uploads')->setPublic(true);
        $config->addVirtualFilesystem('images', 'uploads/images');

        $container->addCompilerPass(new RegisterVirtualFilesystemsPass());
        $container->compile();

        $container->set('contao.filesystem.mount_manager', $this->createStub(MountManager::class));
        $container->set('contao.filesystem.dbafs_manager', $this->createStub(DbafsManager::class));

        $files = $container->get('contao.filesystem.virtual.files');
        $files->setExtraMetadata('images-other/photo.jpg', new ExtraMetadata());

        $validator = $this->createMock(MetadataValidatorInterface::class);
        $validator
            ->expects($this->once())
            ->method('validate')
            ->willReturn(new ConstraintViolationList())
        ;

        $container->set('validator', $validator);
        $files->setExtraMetadata('images/photo.jpg', new ExtraMetadata());
    }

    public function testValidatorsFollowResolvedPathsAcrossOverlappingFilesystems(): void
    {
        $container = $this->createContainerWithMetaWizard();
        $container->register('contao.filesystem.virtual_registry', VirtualFilesystemRegistry::class)->setPublic(true);
        $container->register('contao.filesystem.mount_manager', MountManager::class)->setSynthetic(true)->setPublic(true);
        $container->register('contao.filesystem.dbafs_manager', DbafsManager::class)->setSynthetic(true)->setPublic(true);

        $config = new FilesystemConfiguration($container);
        $config->addVirtualFilesystem('files', 'uploads');
        $config->addVirtualFilesystem('images', 'uploads/images');
        $config->addVirtualFilesystem('other', 'uploads-other');

        foreach (['first' => 'files', 'second' => 'files', 'third' => 'images'] as $id => $name) {
            $container->register($id, MetadataValidatorInterface::class)
                ->setSynthetic(true)
                ->setPublic(true)
                ->addTag('contao.filesystem.metadata_validator', ['filesystem' => $name])
            ;
        }

        $container->getDefinition('first')->addTag('contao.filesystem.metadata_validator', ['filesystem' => 'images']);
        $container->addCompilerPass(new RegisterVirtualFilesystemsPass());
        $container->compile();

        $current = new ExtraMetadata(['credit' => 'old']);
        $proposed = new ExtraMetadata(['credit' => 'new']);

        $manager = $this->createMock(DbafsManager::class);
        $manager
            ->expects($this->exactly(3))
            ->method('getExtraMetadata')
            ->willReturn($current)
        ;
        $manager
            ->expects($this->once())
            ->method('setExtraMetadata')
            ->with('uploads-other/photo.jpg', $proposed)
        ;

        $container->set('contao.filesystem.mount_manager', $this->createStub(MountManager::class));
        $container->set('contao.filesystem.dbafs_manager', $manager);

        $registry = $container->get('contao.filesystem.virtual_registry');
        $registry->get('other')->setExtraMetadata('photo.jpg', $proposed);

        foreach (['first', 'second', 'third'] as $id) {
            $validator = $this->createMock(MetadataValidatorInterface::class);
            $validator
                ->expects($this->exactly(2))
                ->method('validate')
                ->with(new MetadataUpdate('uploads/images/photo.jpg', $current, $proposed))
                ->willReturn(new ConstraintViolationList([new ConstraintViolation($id, null, [], $proposed, 'credit', 'new')]))
            ;

            $container->set($id, $validator);
        }

        foreach (['files' => 'images/photo.jpg', 'images' => 'photo.jpg'] as $name => $path) {
            try {
                $registry->get($name)->setExtraMetadata($path, $proposed);

                $this->fail('Expected metadata violations.');
            } catch (InvalidMetadataException $exception) {
                $this->assertSame($proposed, $exception->getValue());
                $this->assertCount(3, $exception->getViolations());
            }
        }
    }

    public function testRejectsValidatorForUnknownFilesystem(): void
    {
        $container = new ContainerBuilder();
        $container->register('contao.filesystem.virtual_registry', VirtualFilesystemRegistry::class);
        $container->register('validator', MetadataValidatorInterface::class)
            ->addTag('contao.filesystem.metadata_validator', ['filesystem' => 'missing'])
        ;

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('validator');

        new RegisterVirtualFilesystemsPass()->process($container);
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

    private function createContainerWithMetaWizard(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->register('contao.filesystem.meta_wizard_validator', MetaWizardValidator::class)
            ->setPublic(true)
            ->addArgument(new AbstractArgument())
        ;

        return $container;
    }
}
