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

use Contao\CoreBundle\Filesystem\FileDownloadHelper;
use Contao\CoreBundle\Filesystem\FilesystemItem;
use Contao\CoreBundle\Filesystem\MountManager;
use Contao\CoreBundle\Filesystem\PublicUri\ContentDispositionOption;
use Contao\CoreBundle\Filesystem\PublicUri\Options;
use Contao\CoreBundle\Filesystem\PublicUri\PublicUriProviderInterface;
use Contao\CoreBundle\Filesystem\PublicUri\TemporaryAccessOption;
use Contao\CoreBundle\Filesystem\VirtualFilesystemException;
use Contao\CoreBundle\Filesystem\VirtualFilesystemRegistry;
use Contao\CoreBundle\Tests\TestCase;
use League\Flysystem\Config;
use League\Flysystem\DirectoryAttributes;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemReader;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use Nyholm\Psr7\Uri;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\UriInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;

class MountManagerTest extends TestCase
{
    public function testGetReturnsNullIfFileDoesNotExist(): void
    {
        $adapter = $this->createMock(FilesystemAdapter::class);
        $adapter
            ->expects($this->once())
            ->method('fileExists')
            ->with('bar/test.zip')
            ->willReturn(false)
        ;
        $adapter
            ->expects($this->never())
            ->method('mimeType')
        ;

        $manager = new MountManager($this->createStub(FileDownloadHelper::class), $this->createStub(VirtualFilesystemRegistry::class));
        $manager->mount($adapter, 'foo');

        $this->assertNull($manager->get('foo/bar/test.zip'));
    }

    public function testGetUsesOnlyMetadataProvidedByTheAdapter(): void
    {
        $adapter = $this->createMock(FilesystemAdapter::class);
        $adapter
            ->expects($this->once())
            ->method('fileExists')
            ->with('bar/test.zip')
            ->willReturn(true)
        ;
        $adapter
            ->expects($this->once())
            ->method('mimeType')
            ->with('bar/test.zip')
            ->willReturn(new FileAttributes('bar/test.zip', null, null, null, 'application/zip'))
        ;
        $adapter
            ->expects($this->never())
            ->method('lastModified')
        ;
        $adapter
            ->expects($this->never())
            ->method('fileSize')
        ;

        $manager = new MountManager($this->createStub(FileDownloadHelper::class), $this->createStub(VirtualFilesystemRegistry::class));
        $manager->mount($adapter, 'foo');

        $item = $manager->get('foo/bar/test.zip');

        $this->assertSame('foo/bar/test.zip', $item->getPath());
        $this->assertTrue($item->isFile());

        $this->assertSame('application/zip', $item->getMimeType());
        $this->assertSame(0, $item->getFileSize());
        $this->assertNull($item->getLastModified());
    }

    public function testGetPreservesAllMetadataProvidedByTheAdapter(): void
    {
        $adapter = $this->createMock(FilesystemAdapter::class);
        $adapter
            ->expects($this->once())
            ->method('fileExists')
            ->with('bar/test.zip')
            ->willReturn(true)
        ;
        $adapter
            ->expects($this->once())
            ->method('mimeType')
            ->with('bar/test.zip')
            ->willReturn(new FileAttributes('bar/test.zip', 1024, null, 123450, 'application/zip'))
        ;
        $adapter
            ->expects($this->never())
            ->method('lastModified')
        ;
        $adapter
            ->expects($this->never())
            ->method('fileSize')
        ;

        $manager = new MountManager($this->createStub(FileDownloadHelper::class), $this->createStub(VirtualFilesystemRegistry::class));
        $manager->mount($adapter, 'foo');

        $item = $manager->get('foo/bar/test.zip');

        $this->assertInstanceOf(FilesystemItem::class, $item);
        $this->assertSame('foo/bar/test.zip', $item->getPath());
        $this->assertSame('application/zip', $item->getMimeType());
        $this->assertSame(1024, $item->getFileSize());
        $this->assertSame(123450, $item->getLastModified());
    }

    public function testMountAdapters(): void
    {
        $manager = $this->getMountManagerWithRootAdapter($rootAdapter = new InMemoryFilesystemAdapter());

        $this->assertSame(
            ['' => $rootAdapter],
            $manager->getMounts(),
            'mounts root adapter by default',
        );

        $manager->mount($filesAdapter = new InMemoryFilesystemAdapter(), 'files');
        $manager->mount($mediaAdapter = new InMemoryFilesystemAdapter(), 'files/media');

        $this->assertSame(
            [
                'files/media' => $mediaAdapter,
                'files' => $filesAdapter,
                '' => $rootAdapter,
            ],
            $manager->getMounts(),
            'lists in descending specificity',
        );

        $manager->mount($newFilesAdapter = new InMemoryFilesystemAdapter(), 'files');

        $this->assertSame(
            [
                'files/media' => $mediaAdapter,
                'files' => $newFilesAdapter,
                '' => $rootAdapter,
            ],
            $manager->getMounts(),
            'allows overwriting existing mount points',
        );
    }

    #[DataProvider('provideCalls')]
    public function testDelegatesCallsToMostSpecificAdapter(array $call, array $expectedDelegateCall): void
    {
        [$delegateMethod, $delegateArguments, $delegateReturn] = $expectedDelegateCall;

        $rootAdapter = $this->mockFilesystemAdapterThatDoesNotReceiveACall($delegateMethod);
        $filesAdapter = $this->mockFilesystemAdapterThatDoesNotReceiveACall($delegateMethod);
        $filesMediaAdapter = $this->mockFilesystemAdapterWithCall($delegateMethod, ['foo', ...$delegateArguments], $delegateReturn);

        $manager = $this->getMountManagerWithRootAdapter($rootAdapter);
        $manager->mount($filesAdapter, 'files');
        $manager->mount($filesMediaAdapter, 'files/media');

        [$method, $arguments, $return] = $call;

        $this->assertSame($return, $manager->$method('files/media/foo', ...$arguments));
    }

    #[DataProvider('provideCalls')]
    public function testFallsBackToRootAdapter(array $call, array $expectedDelegateCall): void
    {
        [$delegateMethod, $delegateArguments, $delegateReturn] = $expectedDelegateCall;

        $rootAdapter = $this->mockFilesystemAdapterWithCall($delegateMethod, ['some/place', ...$delegateArguments], $delegateReturn);
        $filesAdapter = $this->mockFilesystemAdapterThatDoesNotReceiveACall($delegateMethod);

        $manager = $this->getMountManagerWithRootAdapter($rootAdapter);
        $manager->mount($filesAdapter, 'files');

        [$method, $arguments, $return] = $call;

        $this->assertSame($return, $manager->$method('some/place', ...$arguments));
    }

    public static function provideCalls(): iterable
    {
        yield 'fileExists' => [
            [
                'fileExists',
                [],
                true,
            ],
            [
                'fileExists',
                [],
                true,
            ],
        ];

        yield 'read' => [
            [
                'read',
                [],
                'foo',
            ],
            [
                'read',
                [],
                'foo',
            ],
        ];

        $streamResource = tmpfile();

        yield 'readStream' => [
            [
                'readStream',
                [],
                $streamResource,
            ],
            [
                'readStream',
                [],
                $streamResource,
            ],
        ];

        yield 'write' => [
            [
                'write',
                ['contents', ['some_config' => 'some_value']],
                null,
            ],
            [
                'write',
                ['contents', new Config(['some_config' => 'some_value'])],
                null,
            ],
        ];

        yield 'writeStream' => [
            [
                'writeStream',
                [$streamResource, ['some_config' => 'some_value']],
                null,
            ],
            [
                'writeStream',
                [$streamResource, new Config(['some_config' => 'some_value'])],
                null,
            ],
        ];

        yield 'delete' => [
            [
                'delete',
                [],
                null,
            ],
            [
                'delete',
                [],
                null,
            ],
        ];

        yield 'delete directory' => [
            [
                'deleteDirectory',
                [],
                null,
            ],
            [
                'deleteDirectory',
                [],
                null,
            ],
        ];

        yield 'create directory' => [
            [
                'createDirectory',
                [['some_config' => 'some_value']],
                null,
            ],
            [
                'createDirectory',
                [new Config(['some_config' => 'some_value'])],
                null,
            ],
        ];

        $fileAttributes = new FileAttributes(
            'dummy',
            1024,
            null,
            123450,
            'application/x-empty',
        );

        yield 'last modified' => [
            [
                'getLastModified',
                [],
                123450,
            ],
            [
                'lastModified',
                [],
                $fileAttributes,
            ],
        ];

        yield 'file size' => [
            [
                'getFileSize',
                [],
                1024,
            ],
            [
                'fileSize',
                [],
                $fileAttributes,
            ],
        ];

        yield 'mime type' => [
            [
                'getMimeType',
                [],
                'application/x-empty',
            ],
            [
                'mimeType',
                [],
                $fileAttributes,
            ],
        ];

        /** @phpstan-ignore function.alreadyNarrowedType */
        if (method_exists(FilesystemAdapter::class, 'directoryExists')) {
            yield 'directoryExists' => [
                [
                    'directoryExists',
                    [],
                    true,
                ],
                [
                    'directoryExists',
                    [],
                    true,
                ],
            ];
        }
    }

    #[DataProvider('provideCallsForFlysystemExceptions')]
    public function testWrapsFlysystemExceptionIntoVirtualFilesystemException(array $call, array $expectedDelegateCall): void
    {
        [$delegateMethod] = $expectedDelegateCall;

        $flysystemException = new class extends \RuntimeException implements FilesystemException {
        };

        $adapter = $this->createMock(FilesystemAdapter::class);
        $adapter
            ->expects($this->once())
            ->method($delegateMethod)
            ->willThrowException($flysystemException)
        ;

        $manager = $this->getMountManagerWithRootAdapter($this->mockFilesystemAdapterThatDoesNotReceiveACall($delegateMethod));
        $manager->mount($adapter, 'some');

        [$method, $arguments] = $call;

        try {
            $result = $manager->$method('some/place', ...$arguments);

            // Make sure to read from the iterator so that the exception will get thrown
            if ('listContents' === $method) {
                iterator_to_array($result);
            }
        } catch (VirtualFilesystemException $e) {
            $this->assertSame($flysystemException, $e->getPrevious());
            $this->assertSame('some/place', $e->getPath());
        }
    }

    public static function provideCallsForFlysystemExceptions(): iterable
    {
        yield from self::provideCalls();

        yield 'copy' => [
            [
                'copy',
                ['some/place/b'],
                null,
            ],
            [
                'copy',
                ['some/place/b'],
                null,
            ],
        ];

        yield 'move' => [
            [
                'move',
                ['some/place/b'],
                null,
            ],
            [
                'move',
                ['some/place/b'],
                null,
            ],
        ];

        yield 'list contents' => [
            [
                'listContents',
                [],
                null,
            ],
            [
                'listContents',
                [],
                null,
            ],
        ];
    }

    public function testFileExistsToleratesNonExistingMountPoints(): void
    {
        $this->assertFalse(new MountManager($this->createStub(FileDownloadHelper::class), $this->createStub(VirtualFilesystemRegistry::class))->fileExists('foo'));
    }

    #[DataProvider('provideListings')]
    public function testListContents(string $path, bool $deep, array $expectedListing): void
    {
        $config = new Config();

        $rootAdapter = new InMemoryFilesystemAdapter();
        $rootAdapter->createDirectory('foo', $config);
        $rootAdapter->createDirectory('foo/bar', $config);
        $rootAdapter->createDirectory('files', $config);
        $rootAdapter->createDirectory('files/things', $config);
        $rootAdapter->createDirectory('files/special', $config);
        $rootAdapter->createDirectory('files/special/place', $config);
        $rootAdapter->write('file1', '', $config);
        $rootAdapter->write('foo/file2', '', $config);
        $rootAdapter->write('foo/bar/file3', '', $config);
        $rootAdapter->write('files/random.txt', '', $config);
        $rootAdapter->write('files/special/place/data.dat', '', $config);

        $filesSpecialAdapter = new InMemoryFilesystemAdapter();
        $filesSpecialAdapter->createDirectory('stuff', $config);
        $filesSpecialAdapter->write('foobar', '', $config);

        $filesMediaExtraAdapter = new InMemoryFilesystemAdapter();
        $filesMediaExtraAdapter->createDirectory('videos', $config);
        $filesMediaExtraAdapter->write('cat.avif', '', $config);
        $filesMediaExtraAdapter->write('videos/funny.mov', '', $config);

        $manager = $this->getMountManagerWithRootAdapter($rootAdapter);
        $manager->mount($filesSpecialAdapter, 'files/special');
        $manager->mount($filesMediaExtraAdapter, 'files/media/extra');

        // Normalize listing for comparison
        $listing = array_map(
            static fn (FilesystemItem $i): string => \sprintf('%s (%s)', $i->getPath(), $i->isFile() ? 'file' : 'dir'),
            [...$manager->listContents($path, $deep)],
        );

        sort($listing);

        $this->assertSame($expectedListing, $listing);
    }

    public static function provideListings(): iterable
    {
        yield 'root, shallow' => [
            '',
            false,
            [
                'file1 (file)',
                'files (dir)',
                'foo (dir)',
            ],
        ];

        yield 'sub directory, shallow' => [
            'foo',
            false,
            [
                'foo/bar (dir)',
                'foo/file2 (file)',
            ],
        ];

        yield 'sub sub directory, shallow' => [
            'foo/bar',
            false,
            [
                'foo/bar/file3 (file)',
            ],
        ];

        yield 'sub directory, deep' => [
            'foo',
            true,
            [
                'foo/bar (dir)',
                'foo/bar/file3 (file)',
                'foo/file2 (file)',
            ],
        ];

        yield 'sub directory with mounts, shallow' => [
            'files',
            false,
            [
                'files/random.txt (file)',
                'files/special (dir)',
                'files/things (dir)',
            ],
        ];

        yield 'root, deep (including virtual directories from mounts)' => [
            '',
            true,
            [
                'file1 (file)',
                'files (dir)',
                // Note: "files/media" must not be reported as a directory here because it is virtual
                // and implicit (i.e. only the explicitly mounted "files/media/extra" is included).
                'files/media/extra (dir)',
                'files/media/extra/cat.avif (file)',
                'files/media/extra/videos (dir)',
                'files/media/extra/videos/funny.mov (file)',
                'files/random.txt (file)',
                'files/special (dir)',
                'files/special/foobar (file)',
                'files/special/stuff (dir)',
                'files/things (dir)',
                'foo (dir)',
                'foo/bar (dir)',
                'foo/bar/file3 (file)',
                'foo/file2 (file)',
            ],
        ];

        yield 'virtual parent directory, shallow' => [
            'files/media',
            false,
            [
                'files/media/extra (dir)',
            ],
        ];

        yield 'virtual parent directory, deep' => [
            'files/media',
            true,
            [
                'files/media/extra (dir)',
                'files/media/extra/cat.avif (file)',
                'files/media/extra/videos (dir)',
                'files/media/extra/videos/funny.mov (file)',
            ],
        ];
    }

    public function testListingUsesOnlyMetadataProvidedByTheAdapter(): void
    {
        // Mock an adapter that does not set the MIME type when listing
        $adapter = $this->createMock(FilesystemAdapter::class);
        $adapter
            ->method('listContents')
            ->willReturnCallback(
                function (string $path, bool $mode): iterable {
                    $this->assertSame(FilesystemReader::LIST_SHALLOW, $mode);

                    if ('' === $path) {
                        return [new DirectoryAttributes('bar')];
                    }

                    if ('bar' === $path) {
                        return [new FileAttributes('bar/test.zip')];
                    }

                    $this->fail('Uncovered listing path.');
                },
            )
        ;
        $adapter
            ->expects($this->never())
            ->method('mimeType')
        ;

        $mountManager = new MountManager($this->createStub(FileDownloadHelper::class), $this->createStub(VirtualFilesystemRegistry::class));
        $mountManager->mount($adapter, 'foo');

        $item = iterator_to_array($mountManager->listContents('foo/bar'))[0];

        $this->assertSame('foo/bar/test.zip', $item->getPath());
        $this->assertSame('application/octet-stream', $item->getMimeType('application/octet-stream'));
    }

    public function testCopyAndMove(): void
    {
        $config = new Config();

        $adapter1 = new InMemoryFilesystemAdapter();
        $adapter1->write('file1', 'file1-content', $config);
        $adapter1->write('file2', 'file2-content', $config);

        $adapter2 = new InMemoryFilesystemAdapter();

        $manager = new MountManager($this->createStub(FileDownloadHelper::class), $this->createStub(VirtualFilesystemRegistry::class));
        $manager->mount($adapter1, 'foo');
        $manager->mount($adapter2, 'bar');

        // Copy in same adapters
        $manager->copy('foo/file1', 'foo/file1-copy');

        $this->assertTrue($manager->fileExists('foo/file1'));
        $this->assertTrue($manager->fileExists('foo/file1-copy'));
        $this->assertSame('file1-content', $adapter1->read('file1-copy'));

        // Copy across adapters
        $manager->copy('foo/file1', 'bar/file1');

        $this->assertTrue($manager->fileExists('foo/file1'));
        $this->assertTrue($manager->fileExists('bar/file1'));
        $this->assertSame('file1-content', $adapter2->read('file1'));

        // Move in same adapter
        $manager->move('foo/file1', 'foo/file1-moved');

        $this->assertFalse($manager->fileExists('foo/file1'));
        $this->assertTrue($manager->fileExists('foo/file1-moved'));
        $this->assertSame('file1-content', $adapter1->read('file1-moved'));

        // Move across adapters
        $manager->move('foo/file2', 'bar/file2');

        $this->assertFalse($manager->fileExists('foo/file2'));
        $this->assertTrue($manager->fileExists('bar/file2'));
        $this->assertSame('file2-content', $adapter2->read('file2'));
    }

    public function testEarlyReturnsForExistenceChecks(): void
    {
        $manager = $this->getMountManagerWithRootAdapter(new InMemoryFilesystemAdapter());

        $this->assertFalse($manager->fileExists(''));
        $this->assertFalse($manager->directoryExists(''));
    }

    public function testGeneratePublicUri(): void
    {
        $fooAdapter = $this->createStub(FilesystemAdapter::class);

        $publicUriProvider1 = $this->createMock(PublicUriProviderInterface::class);
        $publicUriProvider1
            ->expects($this->exactly(2))
            ->method('getUri')
            ->willReturnCallback(
                function (FilesystemAdapter $adapter, string $adapterPath, Options|null $options) use ($fooAdapter): UriInterface|null {
                    if ('bar/baz.jpg' !== $adapterPath) {
                        return null;
                    }

                    $this->assertSame($fooAdapter, $adapter);
                    $this->assertNull($options);

                    return new Uri('https://example.com/files/bar/baz.jpg');
                },
            )
        ;

        $options = $this->createStub(Options::class);

        $publicUriProvider2 = $this->createMock(PublicUriProviderInterface::class);
        $publicUriProvider2
            ->expects($this->once())
            ->method('getUri')
            ->with($fooAdapter, 'other.jpg', $options)
            ->willReturn(new Uri('https://some-service.org/user42/other.jpg'))
        ;

        $registry = new VirtualFilesystemRegistry($this->createStub(ContainerInterface::class), ['documents' => ['prefix' => 'foo']]);

        $mountManager = new MountManager($this->createStub(FileDownloadHelper::class), $registry, [$publicUriProvider1, $publicUriProvider2]);
        $mountManager->mount($fooAdapter, 'foo');

        $this->assertSame(
            'https://example.com/files/bar/baz.jpg',
            (string) $mountManager->generatePublicUri('documents', 'bar/baz.jpg'),
        );

        $this->assertSame(
            'https://some-service.org/user42/other.jpg',
            (string) $mountManager->generatePublicUri('documents', 'other.jpg', $options),
        );
    }

    public function testGeneratePublicUriReturnsNullIfNoProviderAndNoTemporaryAccessOption(): void
    {
        $fooAdapter = $this->createStub(FilesystemAdapter::class);

        $fileDownloadHelper = $this->createMock(FileDownloadHelper::class);
        $fileDownloadHelper
            ->expects($this->never())
            ->method('generateUrl')
        ;

        $publicUriProvider = $this->createMock(PublicUriProviderInterface::class);
        $publicUriProvider
            ->expects($this->once())
            ->method('getUri')
            ->with($fooAdapter, 'bar/baz.jpg', null)
            ->willReturn(null)
        ;

        $registry = new VirtualFilesystemRegistry($this->createStub(ContainerInterface::class), ['documents' => ['prefix' => 'foo']]);

        $mountManager = new MountManager($fileDownloadHelper, $registry, [$publicUriProvider]);
        $mountManager->mount($fooAdapter, 'foo');

        $this->assertNull($mountManager->generatePublicUri('documents', 'bar/baz.jpg'));
    }

    #[DataProvider('provideTemporaryPublicUriDispositions')]
    public function testGeneratePublicUriFallsBackToTemporaryPublicUriWithDisposition(string $expectedDisposition, ContentDispositionOption|null $contentDispositionOption = null): void
    {
        $fooAdapter = $this->createStub(FilesystemAdapter::class);
        $temporaryAccessOption = TemporaryAccessOption::createFromContent(60, ['foo' => 'bar']);

        $options = Options::create();
        $options = $options->withSetting(Options::OPTION_TEMPORARY_ACCESS_INFORMATION, $temporaryAccessOption);

        if ($contentDispositionOption) {
            $options = $options->withSetting(Options::OPTION_CONTENT_DISPOSITION_TYPE, $contentDispositionOption);
        }

        $fileDownloadHelper = $this->createMock(FileDownloadHelper::class);
        $fileDownloadHelper
            ->expects($this->once())
            ->method('generateUrl')
            ->with('documents', 'bar/baz.jpg', $temporaryAccessOption, null, $expectedDisposition)
            ->willReturn('https://example.com/not-relevant-for-this-test')
        ;

        $publicUriProvider = $this->createMock(PublicUriProviderInterface::class);
        $publicUriProvider
            ->expects($this->once())
            ->method('getUri')
            ->with($fooAdapter, 'bar/baz.jpg', $options)
            ->willReturn(null)
        ;

        $registry = new VirtualFilesystemRegistry($this->createStub(ContainerInterface::class), ['documents' => ['prefix' => 'foo']]);

        $mountManager = new MountManager($fileDownloadHelper, $registry, [$publicUriProvider]);
        $mountManager->mount($fooAdapter, 'foo');

        $this->assertSame('https://example.com/not-relevant-for-this-test', (string) $mountManager->generatePublicUri('documents', 'bar/baz.jpg', $options));
    }

    public static function provideTemporaryPublicUriDispositions(): iterable
    {
        yield 'Default disposition inline' => [
            HeaderUtils::DISPOSITION_INLINE,
        ];

        yield 'Explicit disposition inline' => [
            HeaderUtils::DISPOSITION_INLINE,
            new ContentDispositionOption(true),
        ];

        yield 'Explicit disposition attachment' => [
            HeaderUtils::DISPOSITION_ATTACHMENT,
            new ContentDispositionOption(false),
        ];
    }

    private function getMountManagerWithRootAdapter(FilesystemAdapter $adapter): MountManager
    {
        return new MountManager($this->createStub(FileDownloadHelper::class), $this->createStub(VirtualFilesystemRegistry::class))->mount($adapter);
    }

    private function mockFilesystemAdapterThatDoesNotReceiveACall(string $method): FilesystemAdapter&MockObject
    {
        $adapter = $this->createMock(FilesystemAdapter::class);
        $adapter
            ->expects($this->never())
            ->method($method)
        ;

        return $adapter;
    }

    private function mockFilesystemAdapterWithCall(string $method, array $expectedArguments, mixed $return): FilesystemAdapter&MockObject
    {
        $adapter = $this->createMock(FilesystemAdapter::class);

        $invocationMocker = $adapter
            ->expects($this->once())
            ->method($method)
            ->willReturnCallback(
                function (...$arguments) use ($expectedArguments): void {
                    foreach ($arguments as $index => $argument) {
                        if ($argument instanceof Config) {
                            $this->assertSame($expectedArguments[$index]->get('some_config'), $argument->get('some_config'));

                            return;
                        }

                        if ($argument instanceof FileAttributes) {
                            $this->assertSame($expectedArguments[$index]->jsonSerialize(), $argument->jsonSerialize());
                        }

                        $this->assertSame($expectedArguments[$index], $argument);
                    }
                },
            )
        ;

        if (null !== $return) {
            $invocationMocker->willReturn($return);
        }

        return $adapter;
    }
}
