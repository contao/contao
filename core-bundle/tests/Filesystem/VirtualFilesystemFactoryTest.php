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

use Contao\CoreBundle\Exception\AccessDeniedException;
use Contao\CoreBundle\File\MetadataLocaleProvider;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsManager;
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Filesystem\FilesystemItem;
use Contao\CoreBundle\Filesystem\FilesystemPermissionChecker;
use Contao\CoreBundle\Filesystem\MountManager;
use Contao\CoreBundle\Filesystem\VirtualFilesystem;
use Contao\CoreBundle\Filesystem\VirtualFilesystemFactory;
use Contao\CoreBundle\Routing\PageFinder;
use Contao\CoreBundle\Tests\TestCase;
use Contao\PageModel;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\SecurityBundle\Security;

class VirtualFilesystemFactoryTest extends TestCase
{
    public function testChecksPermissionsOnlyForTheConfiguredFilesystem(): void
    {
        $mounts = $this->createMock(MountManager::class);
        $mounts
            ->expects($this->once())
            ->method('read')
            ->with('uploads/example.txt')
            ->willReturn('example')
        ;

        $factory = new VirtualFilesystemFactory($mounts, $this->createStub(DbafsManager::class), new MetadataLocaleProvider($this->createStub(PageFinder::class)));
        $checker = new FilesystemPermissionChecker($this->createStub(Security::class), 'uploads');
        $restricted = $factory('uploads', permissionChecker: $checker);

        $this->assertSame('example', $factory('uploads')->read('example.txt'));

        $this->expectException(AccessDeniedException::class);

        $restricted->read('example.txt');
    }

    public function testResolvesLocalesPerReadWithoutChangingCachedMetadata(): void
    {
        $page = $this->createClassWithPropertiesStub(PageModel::class);
        $page->language = 'de-CH';
        $page->rootFallbackLanguage = 'en';

        $pageFinder = $this->createStub(PageFinder::class);
        $pageFinder
            ->method('getCurrentPage')
            ->willReturn($page)
        ;

        $cached = new ExtraMetadata()->withTranslations([
            'de_CH' => ['title' => 'Zürich'],
            'en' => ['title' => 'Zurich', 'alt' => 'Skyline'],
        ]);

        $manager = $this->createStub(DbafsManager::class);
        $manager
            ->method('getExtraMetadata')
            ->willReturn($cached)
        ;
        $manager
            ->method('match')
            ->willReturn(true)
        ;
        $manager
            ->method('listContents')
            ->willReturnCallback(
                static function (): \Generator {
                    yield new FilesystemItem(true, 'photo.jpg');
                },
            )
        ;

        $factory = new VirtualFilesystemFactory($this->createStub(MountManager::class), $manager, new MetadataLocaleProvider($pageFinder));

        $filesystem = $factory();
        $first = $filesystem->getExtraMetadata('photo.jpg');

        $this->assertSame('Zürich', $first->getDefault()->getTitle());
        $this->assertSame('Skyline', $first->getDefault()->getAlt());
        $this->assertSame('Zürich', $filesystem->listContents('')->toArray()[0]->getExtraMetadata()->getDefault()->getTitle());

        $page->language = 'en';

        $this->assertSame('Zurich', $filesystem->getExtraMetadata('photo.jpg')->getDefault()->getTitle());
        $this->assertSame('Zürich', $first->getDefault()->getTitle());
        $this->assertTrue($cached->getDefault()->empty());
    }

    #[DataProvider('provideReadOnlyValues')]
    public function testCreatesVirtualFilesystemInstances(bool $readonly): void
    {
        $mountManager = $this->createStub(MountManager::class);
        $dbafsManager = $this->createStub(DbafsManager::class);

        $localeProvider = new MetadataLocaleProvider($this->createStub(PageFinder::class));
        $factory = new VirtualFilesystemFactory($mountManager, $dbafsManager, $localeProvider);
        $dbafs = $factory('some/prefix', $readonly);

        $reflection = new \ReflectionClass(VirtualFilesystem::class);

        $expectedValues = [
            'mountManager' => $mountManager,
            'dbafsManager' => $dbafsManager,
            'prefix' => 'some/prefix',
            'readonly' => $readonly,
            'localeProvider' => $localeProvider,
        ];

        foreach ($expectedValues as $propertyName => $value) {
            $property = $reflection->getProperty($propertyName);
            $this->assertSame($value, $property->getValue($dbafs));
        }
    }

    public static function provideReadOnlyValues(): iterable
    {
        yield 'protected' => [true];
        yield 'accessible' => [false];
    }
}
