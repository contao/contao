<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Filesystem;

use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;
use Contao\CoreBundle\Filesystem\VirtualFilesystemRegistry;
use Contao\CoreBundle\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\ServiceLocator;

class VirtualFilesystemRegistryTest extends TestCase
{
    public function testLoadsFilesystemsOnlyWhenRequested(): void
    {
        $filesystem = $this->createStub(VirtualFilesystemInterface::class);

        $locator = $this->createMock(ContainerInterface::class);
        $locator
            ->expects($this->once())
            ->method('get')
            ->with('files')
            ->willReturn($filesystem)
        ;

        $filesystems = ['files' => ['prefix' => 'files', 'api_exposure' => true, 'api_path' => '/files']];
        $registry = new VirtualFilesystemRegistry($locator, $filesystems);

        $this->assertTrue($registry->has('files'));
        $this->assertFalse($registry->has('unknown'));
        $this->assertSame($filesystems, $registry->findByTags());
        $this->assertSame($filesystems, $registry->findByTags(['api_exposure' => true]));
        $this->assertSame($filesystems['files'], $registry->getTags('files'));
        $this->assertSame($filesystem, $registry->get('files'));
    }

    public function testResolvesTheCanonicalFilesystemForAView(): void
    {
        $files = $this->createStub(VirtualFilesystemInterface::class);
        $view = $this->createStub(VirtualFilesystemInterface::class);

        $registry = new VirtualFilesystemRegistry(
            new ServiceLocator(['files' => static fn () => $files, 'api_files' => static fn () => $view]),
            ['files' => ['identity' => 'files'], 'api_files' => ['identity' => 'files']],
        );

        $this->assertSame('api_files', $registry->getName($view));
        $this->assertSame('files', $registry->getName($files));
        $this->assertNull($registry->getName($this->createStub(VirtualFilesystemInterface::class)));
        $this->assertNull($registry->getNameHash($this->createStub(VirtualFilesystemInterface::class)));
        $this->assertNull($registry->getByNameHash('api_files'));
        $this->assertSame($view, $registry->get('api_files'));
        $this->assertSame($files, $registry->getCanonical($registry->getIdentity($view)));
    }

    public function testNameHashesUseUnpaddedUrlSafeBase64(): void
    {
        $files = $this->createStub(VirtualFilesystemInterface::class);
        $view = $this->createStub(VirtualFilesystemInterface::class);

        $registry = new VirtualFilesystemRegistry(
            new ServiceLocator(['files' => static fn () => $files, 'files#readonly' => static fn () => $view]),
            ['files' => [], 'files#readonly' => ['identity' => 'files']],
        );

        $this->assertSame('GmzVJ1v-3FA', $registry->getNameHash($files));
        $this->assertSame('Q3OqE_GJbfA', $registry->getNameHash($view));
        $this->assertSame($view, $registry->getByNameHash('Q3OqE_GJbfA'));
    }

    public function testRejectsViewKeysAsCanonicalIdentities(): void
    {
        $registry = new VirtualFilesystemRegistry(new ServiceLocator([]), ['api_files' => ['identity' => 'files']]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('"api_files" is a view, not a filesystem identity.');

        $registry->getCanonical('api_files');
    }

    public function testHasFilesystemWithoutTags(): void
    {
        $registry = new VirtualFilesystemRegistry(new ServiceLocator([]), ['files' => []]);

        $this->assertTrue($registry->has('files'));
        $this->assertSame([], $registry->getTags('files'));
    }

    #[DataProvider('provideCriteria')]
    public function testFiltersTagsStrictly(array $criteria, array $expected): void
    {
        $filesystems = [
            'files' => ['api_exposure' => true, 'api_path' => '/files', 'optional' => null],
            'backups' => ['api_exposure' => false],
            'other' => ['api_exposure' => 1],
            'untagged' => [],
        ];

        $registry = new VirtualFilesystemRegistry(new ServiceLocator([]), $filesystems);

        $this->assertSame(array_intersect_key($filesystems, array_flip($expected)), $registry->findByTags($criteria));
    }

    public static function provideCriteria(): iterable
    {
        yield 'all' => [[], ['files', 'backups', 'other', 'untagged']];
        yield 'boolean' => [['api_exposure' => true], ['files']];
        yield 'integer' => [['api_exposure' => 1], ['other']];
        yield 'false excludes missing' => [['api_exposure' => false], ['backups']];
        yield 'null excludes missing' => [['optional' => null], ['files']];
        yield 'all criteria match' => [['api_exposure' => true, 'api_path' => '/files'], ['files']];
        yield 'one criterion differs' => [['api_exposure' => true, 'api_path' => '/backups'], []];
        yield 'unknown tag' => [['unknown' => true], []];
    }

    #[DataProvider('provideLookupMethods')]
    public function testRejectsUnknownIdentifiers(string $method): void
    {
        $registry = new VirtualFilesystemRegistry(new ServiceLocator([]), []);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('A virtual filesystem with the name "unknown" does not exist.');

        $registry->$method('unknown');
    }

    public static function provideLookupMethods(): iterable
    {
        yield ['get'];
        yield ['getCanonical'];
        yield ['getTags'];
    }
}
