<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Filesystem\Reference;

use Contao\CoreBundle\Filesystem\CompositeMetadataValidator;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsInterface;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsManager;
use Contao\CoreBundle\Filesystem\Dbafs\UnableToResolveUuidException;
use Contao\CoreBundle\Filesystem\DirectoryFilterVirtualFilesystem;
use Contao\CoreBundle\Filesystem\MountManager;
use Contao\CoreBundle\Filesystem\Reference\FilesystemReference;
use Contao\CoreBundle\Filesystem\Reference\FilesystemReferenceSerializer;
use Contao\CoreBundle\Filesystem\VirtualFilesystem;
use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;
use Contao\CoreBundle\Filesystem\VirtualFilesystemRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Uuid;

class FilesystemReferenceTest extends TestCase
{
    private DbafsManager $manager;
    private VirtualFilesystem $photos;
    private VirtualFilesystem $animals;
    private VirtualFilesystem $readonly;
    private FilesystemReferenceSerializer $serializer;

    protected function setUp(): void
    {
        $mounts = $this->createStub(MountManager::class);
        $this->manager = new DbafsManager($this->createStub(EventDispatcherInterface::class), $this->createStub(VirtualFilesystemRegistry::class), new CompositeMetadataValidator());
        $this->photos = new VirtualFilesystem($mounts, $this->manager, 'files/photos');
        $this->animals = new VirtualFilesystem($mounts, $this->manager, 'files/photos/zoo');
        $this->readonly = new VirtualFilesystem($mounts, $this->manager, 'files/photos/zoo', true);

        $registry = new VirtualFilesystemRegistry(
            new ServiceLocator([
                'photos' => fn () => $this->photos,
                'animals' => fn () => $this->animals,
                'animals#readonly' => fn () => $this->readonly,
            ]),
            [
                'photos' => [],
                'animals' => [],
                'animals#readonly' => ['identity' => 'animals'],
            ],
        );

        $this->serializer = new FilesystemReferenceSerializer($registry, $this->manager);
    }

    #[DataProvider('providePaths')]
    public function testPathRoundTrip(string $path, string $uri): void
    {
        $reference = new FilesystemReference($this->readonly, $path);

        $this->assertSame($uri, $this->serializer->serialize($reference));
        $this->assertSame($this->animals, $this->serializer->deserialize($uri)->filesystem);

        $restored = $this->serializer->deserialize($uri, $this->readonly);

        $this->assertSame($this->readonly, $restored->filesystem);
        $this->assertSame($path, $restored->location);
    }

    public static function providePaths(): iterable
    {
        yield ['', 'vfs:animals/'];
        yield ['zebra.jpg', 'vfs:animals/zebra.jpg'];
        yield ['ä/a ?#%2F', 'vfs:animals/%C3%A4/a%20%3F%23%252F'];
        yield ['550e8400-e29b-41d4-a716-446655440000', 'vfs:animals/550e8400-e29b-41d4-a716-446655440000'];
    }

    public function testAnonymousReferencesAreLocalToTheirInstance(): void
    {
        $anonymous = $this->createStub(VirtualFilesystemInterface::class);
        $reference = new FilesystemReference($anonymous, 'dir/../zebra.jpg');

        $this->assertSame($anonymous, $reference->filesystem);
        $this->assertSame('zebra.jpg', $reference->location);

        $this->expectException(\InvalidArgumentException::class);

        $this->serializer->serialize($reference);
    }

    public function testRejectsWrongView(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->serializer->deserialize('vfs:animals/zebra.jpg', $this->photos);
    }

    public function testUuidSelectsItsOwnerUnlessAViewIsSupplied(): void
    {
        $parent = Uuid::v4();
        $child = Uuid::v4();

        $this->registerUuid($parent, $this->photos, 'files/photos', 'zoo/zebra.jpg');
        $this->registerUuid($child, $this->animals, 'files/photos/zoo', 'zebra.jpg');

        $uri = $this->serializer->serialize(new FilesystemReference($this->readonly, $child));
        $this->assertSame('vfs:'.$child, $uri);
        $this->assertSame($this->animals, $this->serializer->deserialize($uri)->filesystem);
        $this->assertSame($this->photos, $this->serializer->deserialize($uri, $this->photos)->filesystem);
        $this->assertSame($this->photos, $this->serializer->deserialize('vfs:'.$parent)->filesystem);

        $reference = $this->serializer->deserialize('vfs:'.$parent, $this->readonly);

        $this->assertSame($this->readonly, $reference->filesystem);
        $this->assertTrue($parent->equals($reference->location));
    }

    public function testRejectsUuidOutsideTargetRoot(): void
    {
        $uuid = Uuid::v4();
        $this->registerUuid($uuid, $this->photos, 'files/photos', 'zoo-private/zebra.jpg');

        $this->expectException(UnableToResolveUuidException::class);

        $this->serializer->deserialize('vfs:'.$uuid, $this->animals);
    }

    public function testRespectsDirectoryFiltersWhenResolvingUuids(): void
    {
        $uuid = Uuid::v4();
        $this->registerUuid($uuid, $this->photos, 'files/photos', 'private/zebra.jpg');

        $public = new DirectoryFilterVirtualFilesystem($this->photos, ['public']);

        $this->expectException(UnableToResolveUuidException::class);

        $this->serializer->deserialize('vfs:'.$uuid, $public);
    }

    public function testRejectsAmbiguousUuid(): void
    {
        $uuid = Uuid::v4();
        $this->registerUuid($uuid, $this->photos, 'files/photos', 'zoo/zebra.jpg');
        $this->registerUuid($uuid, $this->animals, 'files/photos/zoo', 'zebra.jpg');

        $this->expectException(\LogicException::class);

        $this->serializer->deserialize('vfs:'.$uuid);
    }

    #[DataProvider('provideInvalidUris')]
    public function testRejectsInvalidUris(string $uri): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->serializer->deserialize($uri);
    }

    public static function provideInvalidUris(): iterable
    {
        yield ['https://animals/a'];
        yield ['vfs:animals'];
        yield ['vfs:/a'];
        yield ['vfs:animals//a'];
        yield ['vfs:animals/../a'];
        yield ['vfs:animals/a/../b'];
        yield ['vfs:animals/a%2Fb'];
        yield ['vfs:animals/a%'];
        yield ['vfs:animals/a?size=3'];
        yield ['vfs:animals%23readonly/a'];
    }

    private function registerUuid(Uuid $uuid, VirtualFilesystemInterface $filesystem, string $prefix, string $path): void
    {
        $dbafs = $this->createStub(DbafsInterface::class);
        $dbafs
            ->method('getPathFromUuid')
            ->willReturnCallback(static fn (Uuid $candidate): string|null => $uuid->equals($candidate) ? $path : null)
        ;

        $this->manager->register($dbafs, $prefix, $filesystem);
    }
}
