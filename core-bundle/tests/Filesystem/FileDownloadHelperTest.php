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

use Contao\CoreBundle\Filesystem\Dbafs\DbafsManager;
use Contao\CoreBundle\Filesystem\DirectoryFilterVirtualFilesystem;
use Contao\CoreBundle\Filesystem\FileDownloadHelper;
use Contao\CoreBundle\Filesystem\FilesystemItem;
use Contao\CoreBundle\Filesystem\MountManager;
use Contao\CoreBundle\Filesystem\PublicUri\TemporaryAccessOption;
use Contao\CoreBundle\Filesystem\Reference\FilesystemReference;
use Contao\CoreBundle\Filesystem\VirtualFilesystem;
use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;
use Contao\CoreBundle\Filesystem\VirtualFilesystemRegistry;
use Contao\CoreBundle\Routing\ScopeMatcher;
use Contao\CoreBundle\Tests\TestCase;
use League\Flysystem\Config;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use League\Flysystem\Local\LocalFilesystemAdapter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;

class FileDownloadHelperTest extends TestCase
{
    private string $phpIniIgnoreUserAbort = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->phpIniIgnoreUserAbort = \ini_get('ignore_user_abort');
    }

    protected function tearDown(): void
    {
        ini_set('ignore_user_abort', $this->phpIniIgnoreUserAbort);

        parent::tearDown();
    }

    #[TestWith(['files'])]
    #[TestWith(['frontend'])]
    #[TestWith(['backend'])]
    public function testLegacyDownloadsUseTheFullMountPath(string $mount): void
    {
        $adapter = new InMemoryFilesystemAdapter();
        $adapter->write('manual.txt', 'legacy', new Config());

        $mountManager = new MountManager()->mount($adapter, $mount);

        $signer = new UriSigner('secret');
        $helper = $this->getFileDownloadHelper($signer);

        $path = $mount.'/manual.txt';
        $url = $signer->sign('https://example.com/_file_stream/'.$path.'?d=attachment&ctx=hash', new \DateInterval('P365D'));
        $response = $helper->handleLegacyRequest(Request::create($url), $path, $mountManager);

        $this->assertSame('attachment; filename=manual.txt', $response->headers->get('Content-Disposition'));
        $this->assertSame('legacy', $this->getResponseContent($response));
        $this->assertSame(404, $helper->handleRequest(Request::create($url), $path)->getStatusCode());
    }

    public function testLegacyDownloadsCheckTheSignatureAndTokenBeforeReading(): void
    {
        $mountManager = $this->createMock(MountManager::class);
        $mountManager
            ->expects($this->never())
            ->method('get')
        ;

        $signer = new UriSigner('secret');
        $helper = $this->getFileDownloadHelper($signer);

        $path = 'files/manual.txt';
        $url = 'https://example.com/_file_stream/'.$path;

        $expired = $signer->sign($url, new \DateTimeImmutable('-1 day'));
        $otherToken = $signer->sign($url.'?t=other', new \DateInterval('PT60S'));

        foreach ([$url, $expired, $otherToken] as $invalidUrl) {
            $this->assertSame(403, $helper->handleLegacyRequest(Request::create($invalidUrl), $path, $mountManager)->getStatusCode());
        }
    }

    public function testHandleRequestRejectsInvalidSignature(): void
    {
        $helper = new FileDownloadHelper(
            $this->mockUriSigner(false),
            $this->createStub(RouterInterface::class),
            $this->createStub(Security::class),
            $this->createStub(VirtualFilesystemRegistry::class),
            $this->mockScopeMatcher(),
        );

        $response = $helper->handleRequest(Request::create('https://example.com/?token='), 'files/my_file.txt');

        $this->assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        $this->assertSame('The provided file URL is not valid.', $response->getContent());
    }

    public function testHandleRequestRejectsInvalidToken(): void
    {
        $helper = new FileDownloadHelper(
            $this->mockUriSigner(true),
            $this->createStub(RouterInterface::class),
            $this->mockSecurity($this->createStub(TokenInterface::class)),
            $this->createStub(VirtualFilesystemRegistry::class),
            $this->mockScopeMatcher(),
        );

        $request = Request::create('https://example.com/?token=incorrect');
        $response = $helper->handleRequest($request, 'files/my_file.txt');

        $this->assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        $this->assertSame('The provided token is not valid.', $response->getContent());
    }

    public function testHandleRequestReturns404IfFileDoesNotExist(): void
    {
        $storage = $this->createMock(VirtualFilesystemInterface::class);
        $storage
            ->expects($this->once())
            ->method('get')
            ->with('files/missing.txt')
            ->willReturn(null)
        ;

        $helper = new FileDownloadHelper(
            $this->mockUriSigner(true),
            $this->createStub(RouterInterface::class),
            $this->mockSecurity(),
            $this->registryFor($storage),
            $this->mockScopeMatcher(),
        );

        $response = $helper->handleRequest(Request::create('https://example.com/?v=GmzVJ1v-3FA'), 'files/missing.txt');

        $this->assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
        $this->assertSame('The requested resource does not exist.', $response->getContent());
    }

    public function testHandleRequestStreamsFileAndSetsHeaders(): void
    {
        $file = $this->createMock(FilesystemItem::class);
        $file
            ->method('isFile')
            ->willReturn(true)
        ;
        $file
            ->expects($this->once())
            ->method('getPath')
            ->willReturn('files/my_file.txt')
        ;
        $file
            ->expects($this->once())
            ->method('getMimeType')
            ->willReturn('text/plain')
        ;

        $stream = fopen('php://temp', 'w+');
        fwrite($stream, 'foo');
        rewind($stream);

        $storage = $this->createMock(VirtualFilesystemInterface::class);
        $storage
            ->expects($this->once())
            ->method('get')
            ->with('files/my_file.txt')
            ->willReturn($file)
        ;
        $storage
            ->expects($this->once())
            ->method('readStream')
            ->with('files/my_file.txt')
            ->willReturn($stream)
        ;

        $helper = new FileDownloadHelper(
            $this->mockUriSigner(true),
            $this->createStub(RouterInterface::class),
            $this->mockSecurity(),
            $this->registryFor($storage),
            $this->mockScopeMatcher(),
        );

        $request = Request::create('https://example.com/?v=GmzVJ1v-3FA&d=attachment&f=custom_name.txt');
        $response = $helper->handleRequest($request, 'files/my_file.txt');

        $this->assertInstanceOf(StreamedResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('text/plain', $response->headers->get('Content-Type'));
        $this->assertSame('attachment; filename=custom_name.txt', $response->headers->get('Content-Disposition'));
        $this->assertSame('foo', $this->getResponseContent($response));
    }

    #[TestWith(['frontend', 'backend'])]
    #[TestWith(['backend', 'frontend'])]
    public function testSignedDownloadUsesTheRegisteredViewAndScope(string $scope, string $otherScope): void
    {
        $inner = $this->getInMemoryStorage();
        $inner->write('public/manual.txt', 'from the view');

        $view = new DirectoryFilterVirtualFilesystem($inner, ['public']);

        $registry = new VirtualFilesystemRegistry(
            new ServiceLocator(['files#readonly' => static fn () => $view]),
            ['files#readonly' => ['identity' => 'files']],
        );

        $router = $this->createStub(RouterInterface::class);
        $router
            ->method('generate')
            ->willReturnCallback(
                static function (string $route, array $params): string {
                    $path = $params['_scope'].'/'.$params['path'];
                    unset($params['_scope'], $params['path']);

                    return 'https://example.com/_file_download/'.$path.'?'.http_build_query($params);
                },
            )
        ;

        $scopeMatcher = $this->createStub(ScopeMatcher::class);
        $scopeMatcher
            ->method('isBackendRequest')
            ->willReturn('backend' === $scope)
        ;

        $helper = new FileDownloadHelper(
            new UriSigner('secret'),
            $router,
            $this->mockSecurity($this->createStub(TokenInterface::class)),
            $registry,
            $scopeMatcher,
        );

        $access = new TemporaryAccessOption(60, 'hash');
        $this->assertNull($helper->generateUrl(new FilesystemReference($inner, 'public/manual.txt'), $access));

        $url = $helper->generateUrl(new FilesystemReference($view, 'public/manual.txt'), $access);
        $this->assertNotNull($url);

        $request = Request::create($url);

        $this->assertSame('/_file_download/'.$scope.'/public/manual.txt', $request->getPathInfo());
        $this->assertSame(403, $helper->handleRequest(Request::create(str_replace('/'.$scope.'/', '/'.$otherScope.'/', $url)), 'public/manual.txt')->getStatusCode());
        $this->assertStringNotContainsString('readonly', $url);
        $this->assertSame('Q3OqE_GJbfA', $request->query->get('v'));
        $this->assertSame(403, $helper->handleRequest(Request::create(str_replace('Q3OqE_GJbfA', 'GmzVJ1v-3FA', $url)), 'public/manual.txt')->getStatusCode());
        $this->assertSame('from the view', $this->getResponseContent($helper->handleRequest($request, 'public/manual.txt')));

        // A valid signature does not bypass the view's directory filter.
        $hidden = $helper->generateUrl(new FilesystemReference($view, 'my_file.txt'), $access);
        $this->assertNotNull($hidden);
        $this->assertSame(404, $helper->handleRequest(Request::create($hidden), 'my_file.txt')->getStatusCode());
    }

    public function testMissingViewReturnsNotFound(): void
    {
        $helper = new FileDownloadHelper(
            $this->mockUriSigner(true),
            $this->createStub(RouterInterface::class),
            $this->mockSecurity(),
            new VirtualFilesystemRegistry(new ServiceLocator([]), []),
            $this->mockScopeMatcher(),
        );

        $response = $helper->handleRequest(Request::create('https://example.com/?v=missing'), 'manual.txt');

        $this->assertSame(404, $response->getStatusCode());
    }

    public function testGenerateUrlRejectsInvalidDisposition(): void
    {
        $storage = $this->getInMemoryStorage();

        $helper = new FileDownloadHelper(
            new UriSigner('secret'),
            $this->createStub(RouterInterface::class),
            $this->createStub(Security::class),
            $this->registryFor($storage),
            $this->mockScopeMatcher(),
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The disposition must be either "attachment" or "inline".');

        $helper->generateUrl(new FilesystemReference($storage, 'files/my_file.txt'), new TemporaryAccessOption(60, 'hash'), null, 'invalid');
    }

    #[TestWith([null])]
    #[TestWith(['manual.txt'])]
    public function testGenerateUrlGeneratesSignedUrlWithExpectedParametersWhenAnonymous(string|null $fileName): void
    {
        $signer = new UriSigner('secret');

        $router = $this->createMock(RouterInterface::class);
        $router
            ->expects($this->once())
            ->method('generate')
            ->with(
                'contao_file_download',
                $this->callback(
                    static fn (array $params): bool => 'files/my_file.txt' === ($params['path'] ?? null)
                    && 'frontend' === ($params['_scope'] ?? null)
                    && $fileName === ($params['f'] ?? null)
                    && HeaderUtils::DISPOSITION_INLINE === ($params['d'] ?? null)
                    && 'content-hash' === ($params['ctx'] ?? null)
                    && !isset($params['t']),
                ),
                UrlGeneratorInterface::ABSOLUTE_URL,
            )
            ->willReturnCallback(static fn (string $_route, array $params): string => 'https://example.com/_file_download/'.$params['path'].'?'.http_build_query($params))
        ;

        $storage = $this->getInMemoryStorage();

        $helper = new FileDownloadHelper(
            $signer,
            $router,
            $this->mockSecurity(),
            $this->registryFor($storage),
            $this->mockScopeMatcher(),
        );

        $url = $helper->generateUrl(
            new FilesystemReference($storage, 'files/my_file.txt'),
            new TemporaryAccessOption(60, 'content-hash'),
            $fileName,
        );

        $this->assertNotNull($url);
        $this->assertStringContainsString('path=files%2Fmy_file.txt', $url);
        $this->assertStringContainsString('d=inline', $url);
        $this->assertStringContainsString('ctx=content-hash', $url);

        $this->assertTrue($signer->checkRequest(Request::create($url)));
    }

    public function testAuthenticatedDownloadKeepsBothTokenAndFileName(): void
    {
        $router = $this->createStub(RouterInterface::class);
        $router
            ->method('generate')
            ->willReturnCallback(static fn (string $route, array $params): string => 'https://example.com/?'.http_build_query($params))
        ;

        $storage = $this->getInMemoryStorage();

        $helper = new FileDownloadHelper(
            new UriSigner('secret'),
            $router,
            $this->mockSecurity($this->createStub(TokenInterface::class)),
            $this->registryFor($storage),
            $this->mockScopeMatcher(),
        );

        $url = $helper->generateUrl(new FilesystemReference($storage, 'manual.txt'), new TemporaryAccessOption(60, 'hash'), 'custom.txt');
        $this->assertNotNull($url);

        $request = Request::create($url);

        $this->assertSame('custom.txt', $request->query->get('f'));
        $this->assertTrue($request->query->has('t'));
    }

    public function testGenerateUrlThrowsIfFileNameIsInvalid(): void
    {
        $storage = $this->getInMemoryStorage();

        $helper = new FileDownloadHelper(
            new UriSigner('secret'),
            $this->createStub(RouterInterface::class),
            $this->createStub(Security::class),
            $this->registryFor($storage),
            $this->mockScopeMatcher(),
        );

        $this->expectException(\InvalidArgumentException::class);

        $helper->generateUrl(
            new FilesystemReference($storage, 'files/my_file.txt'),
            new TemporaryAccessOption(60, 'hash'),
            'résumé.pdf',
            HeaderUtils::DISPOSITION_ATTACHMENT,
        );
    }

    #[DataProvider('provideInlineContext')]
    public function testGenerateAndHandleInlineUrl(array|null $context): void
    {
        $helper = $this->getFileDownloadHelper();
        $url = $helper->generateInlineUrl('https://example.com/', 'my_file.txt', $context);

        $onProcess = function (FilesystemItem $item, array $resolvedContext) use ($context): Response|null {
            $this->assertSame('my_file.txt', $item->getPath());
            $this->assertSame($context ?? [], $resolvedContext);

            return null;
        };

        $response = $helper->handle(Request::create($url), $this->getInMemoryStorage(), $onProcess);

        $this->assertInstanceOf(StreamedResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('text/plain', $response->headers->get('Content-Type'));
        $this->assertNull($response->headers->get('Content-Disposition'));

        $this->assertSame('foo', $this->getResponseContent($response));
    }

    public static function provideInlineContext(): iterable
    {
        yield 'without context' => [
            null,
        ];

        yield 'with context' => [
            ['foo' => 'bar', 'foobar' => 'baz'],
        ];
    }

    #[DataProvider('provideDownloadContext')]
    public function testGenerateAndHandleDownloadUrl(string|null $fileName, array|null $context): void
    {
        $helper = $this->getFileDownloadHelper();
        $url = $helper->generateDownloadUrl('https://example.com/', 'my_file.txt', $fileName, $context);

        $onProcess = function (FilesystemItem $item, array $resolvedContext) use ($context): Response|null {
            $this->assertSame('my_file.txt', $item->getPath());
            $this->assertSame($context ?? [], $resolvedContext);

            return null;
        };

        $response = $helper->handle(Request::create($url), $this->getInMemoryStorage(), $onProcess);

        $this->assertInstanceOf(StreamedResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('text/plain', $response->headers->get('Content-Type'));
        $this->assertSame('attachment; filename='.($fileName ?? 'my_file.txt'), $response->headers->get('Content-Disposition'));
        $this->assertSame('foo', $this->getResponseContent($response));
    }

    public function testHandleLocalDownloadUrl(): void
    {
        $adapter = new LocalFilesystemAdapter(Path::canonicalize(__DIR__.'/../Fixtures/files/data'));

        $mountManager = new MountManager();
        $mountManager->mount($adapter);

        $storage = new VirtualFilesystem($mountManager, $this->createStub(DbafsManager::class));

        $helper = $this->getFileDownloadHelper();
        $url = $helper->generateDownloadUrl('https://example.com/', 'data.csv', 'data.csv');
        $response = $helper->handle(Request::create($url), $storage);

        $this->assertInstanceOf(BinaryFileResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('attachment; filename=data.csv', $response->headers->get('Content-Disposition'));
        $this->assertSame("foo,bar\n", $this->getResponseContent($response));
    }

    public function testGenerateAndHandleDownloadUrlUnknownMimeType(): void
    {
        $helper = $this->getFileDownloadHelper();
        $url = $helper->generateDownloadUrl('https://example.com/', 'my_file.unknown');

        $response = $helper->handle(Request::create($url), $this->getInMemoryStorage());

        $this->assertInstanceOf(StreamedResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('application/octet-stream', $response->headers->get('Content-Type'));
        $this->assertSame('attachment; filename=my_file.unknown', $response->headers->get('Content-Disposition'));
        $this->assertSame('foo', $this->getResponseContent($response));
    }

    #[DataProvider('provideDownloadRequests')]
    public function testDetectsDownloadRequests(string $url, bool $expected): void
    {
        $this->assertSame($expected, $this->getFileDownloadHelper()->isDownloadRequest(Request::create($url)));
    }

    public static function provideDownloadRequests(): iterable
    {
        yield 'download URL' => ['https://example.com/?_hash=foo&p=my_file.txt', true];
        yield 'signed URL without path' => ['https://example.com/?_hash=foo', false];
        yield 'path without signature' => ['https://example.com/?p=my_file.txt', false];
        yield 'regular URL' => ['https://example.com/', false];
    }

    public function testPreservesQueryParameters(): void
    {
        $helper = $this->getFileDownloadHelper();
        $url = $helper->generateDownloadUrl('https://example.com/path?foo=bar', 'my_file.txt');

        $this->assertTrue(str_ends_with($url, '&d=attachment&foo=bar&p=my_file.txt'));
    }

    public function testRemovesParametersOfPreviousDownloadUrls(): void
    {
        $helper = $this->getFileDownloadHelper();
        $downloadUrl = $helper->generateDownloadUrl('https://example.com/path?foo=bar', 'my_file.txt', 'custom_name.txt', ['id' => 1]);

        $this->assertSame(
            $helper->generateInlineUrl('https://example.com/path?foo=bar', 'my_file.unknown', ['id' => 2]),
            $helper->generateInlineUrl($downloadUrl, 'my_file.unknown', ['id' => 2]),
        );

        $this->assertSame(
            $helper->generateDownloadUrl('https://example.com/path?foo=bar', 'my_file.unknown'),
            $helper->generateDownloadUrl($downloadUrl, 'my_file.unknown'),
        );
    }

    public static function provideDownloadContext(): iterable
    {
        yield 'without filename or context' => [
            null,
            null,
        ];

        yield 'with filename' => [
            'custom_name.txt',
            null,
        ];

        yield 'with context' => [
            'custom_name.txt',
            ['foo' => 'bar', 'foobar' => 'baz'],
        ];

        yield 'with filename and context' => [
            'custom_name.txt',
            ['foo' => 'bar', 'foobar' => 'baz'],
        ];
    }

    private function mockUriSigner(bool $checkRequestResult): UriSigner
    {
        $signer = $this->createMock(UriSigner::class);
        $signer
            ->expects($this->once())
            ->method('checkRequest')
            ->willReturn($checkRequestResult)
        ;

        return $signer;
    }

    private function mockSecurity(TokenInterface|null $token = null): Security
    {
        $security = $this->createStub(Security::class);
        $security
            ->method('getToken')
            ->willReturn($token)
        ;

        return $security;
    }

    private function getInMemoryStorage(): VirtualFilesystem
    {
        $adapter = new InMemoryFilesystemAdapter();
        $adapter->write('my_file.txt', 'foo', new Config());
        $adapter->write('my_file.unknown', 'foo', new Config());

        $mountManager = new MountManager();
        $mountManager->mount($adapter);

        return new VirtualFilesystem($mountManager, $this->createStub(DbafsManager::class));
    }

    private function getResponseContent(Response $response): string
    {
        ob_start();

        $response->sendContent();

        return ob_get_clean();
    }

    private function registryFor(VirtualFilesystemInterface $storage): VirtualFilesystemRegistry
    {
        return new VirtualFilesystemRegistry(new ServiceLocator(['files' => static fn () => $storage]), ['files' => []]);
    }

    private function getFileDownloadHelper(UriSigner|null $signer = null): FileDownloadHelper
    {
        return new FileDownloadHelper(
            $signer ?? new UriSigner('secret'),
            $this->createStub(RouterInterface::class),
            $this->mockSecurity(),
            $this->createStub(VirtualFilesystemRegistry::class),
            $this->mockScopeMatcher(),
        );
    }
}
