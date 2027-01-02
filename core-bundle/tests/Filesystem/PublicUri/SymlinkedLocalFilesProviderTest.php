<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Filesystem\PublicUri;

use Contao\CoreBundle\Filesystem\Dbafs\Dbafs;
use Contao\CoreBundle\Filesystem\PublicUri\SymlinkedLocalFilesProvider;
use Contao\CoreBundle\Tests\TestCase;
use League\Flysystem\Local\LocalFilesystemAdapter;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

class SymlinkedLocalFilesProviderTest extends TestCase
{
    public function testGetUri(): void
    {
        $adapter = $this->createMock(LocalFilesystemAdapter::class);
        $adapter
            ->expects($this->exactly(2))
            ->method('fileExists')
            ->willReturnMap([
                ['path/to/resource.txt', true],
                ['path/'.Dbafs::FILE_MARKER_PUBLIC, true],
            ])
        ;

        $adapter
            ->expects($this->once())
            ->method('directoryExists')
            ->with('path')
            ->willReturn(true)
        ;

        $request = $this->createStub(Request::class);
        $request
            ->method('getSchemeAndHttpHost')
            ->willReturn('https://example.com')
        ;

        $requestStack = $this->createStub(RequestStack::class);
        $requestStack
            ->method('getCurrentRequest')
            ->willReturn($request)
        ;

        $provider = new SymlinkedLocalFilesProvider($adapter, 'upload/dir', $requestStack);
        $uri = $provider->getUri($adapter, 'path/to/resource.txt', null);

        $this->assertNotNull($uri);
        $this->assertSame('https://example.com/upload/dir/path/to/resource.txt', (string) $uri);
    }

    public function testGetUriWithNonMatchingAdapter(): void
    {
        $provider = new SymlinkedLocalFilesProvider(
            $this->createStub(LocalFilesystemAdapter::class),
            'upload/dir',
            $this->createStub(RequestStack::class),
        );

        $uri = $provider->getUri(
            $this->createStub(LocalFilesystemAdapter::class),
            'path/to/resource.txt',
            null,
        );

        $this->assertNull($uri);
    }

    public function testGetUriReturnsNullIfResourceIsNotPublic(): void
    {
        $adapter = $this->createMock(LocalFilesystemAdapter::class);
        $adapter
            ->expects($this->exactly(3))
            ->method('fileExists')
            ->willReturnMap([
                ['path/to/resource.txt', true],
                // No public marker anywhere in the checked chunks.
                ['path/'.Dbafs::FILE_MARKER_PUBLIC, false],
                ['path/to/'.Dbafs::FILE_MARKER_PUBLIC, false],
            ])
        ;

        $adapter
            ->expects($this->exactly(2))
            ->method('directoryExists')
            ->willReturnMap([
                ['path', true],
                ['path/to', true],
            ])
        ;

        $provider = new SymlinkedLocalFilesProvider($adapter, 'upload/dir', new RequestStack());
        $uri = $provider->getUri($adapter, 'path/to/resource.txt', null);

        $this->assertNull($uri);
    }

    #[DataProvider('getNestedPaths')]
    public function testChecksTheFullPathOfTheParentFolders(string $publicFolder, string $path, string|null $expected): void
    {
        $adapter = $this->createStub(LocalFilesystemAdapter::class);
        $adapter
            ->method('fileExists')
            ->willReturnCallback(static fn (string $file): bool => \in_array($file, [$path, $publicFolder.'/'.Dbafs::FILE_MARKER_PUBLIC], true))
        ;

        $adapter
            ->method('directoryExists')
            ->willReturn(true)
        ;

        $provider = new SymlinkedLocalFilesProvider($adapter, 'files', new RequestStack());
        $uri = $provider->getUri($adapter, $path, null);

        $this->assertSame($expected, $uri ? (string) $uri : null);
    }

    public static function getNestedPaths(): iterable
    {
        yield 'public folder on the second level' => [
            'contao/media',
            'contao/media/video.mp4',
            '/files/contao/media/video.mp4',
        ];

        yield 'public parent folder of a nested folder' => [
            'contao/media',
            'contao/media/2027/video.mp4',
            '/files/contao/media/2027/video.mp4',
        ];

        yield 'private folder with the name of a public folder' => [
            'downloads',
            'internal/downloads/document.pdf',
            null,
        ];
    }
}
