<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\HttpClient;

use Contao\CoreBundle\HttpClient\NoPrivateNetworkExceptRootPagesHttpClient;
use Contao\CoreBundle\Routing\ContentUrlGenerator;
use Contao\CoreBundle\Tests\TestCase;
use Contao\Model\Collection;
use Contao\PageModel;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpClient\CachingHttpClient;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\AsyncResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpClient\ScopingHttpClient;
use Symfony\Component\HttpClient\TraceableHttpClient;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Contracts\Cache\TagAwareCacheInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class NoPrivateNetworkExceptRootPagesHttpClientTest extends TestCase
{
    protected function tearDown(): void
    {
        $this->resetStaticProperties([IpUtils::class]);

        parent::tearDown();
    }

    public function testRegularExternalRequest(): void
    {
        $response = new MockResponse('response');

        $client = $this->createClient(
            function (string $method, string $url, array $options) use ($response): ResponseInterface {
                $this->assertSame('GET', $method);
                $this->assertSame('https://example.com/foo?bar=baz', $url);
                $this->assertSame(0, $options['max_redirects']);

                return $response;
            },
            expectInternalRequests: false,
        );

        $response = $client->request('GET', 'https://example.com/foo?bar=baz', ['resolve' => ['example.com' => '172.66.147.243']]);
        $this->assertInstanceOf(AsyncResponse::class, $response);
        $this->assertSame('response', $response->getContent());
    }

    #[DataProvider('getInternalRequests')]
    public function testInternalRequests(string $allowedOrigin, array $disallowedUrls): void
    {
        $resolve = [];
        $resolve[parse_url($allowedOrigin, PHP_URL_HOST)] = '127.0.0.1';

        foreach ($disallowedUrls as $disallowedUrl) {
            $resolve[parse_url($disallowedUrl, PHP_URL_HOST)] = '127.0.0.1';
        }

        $response = new MockResponse('response');

        $client = $this->createClient(
            function (string $method, string $url, array $options) use ($allowedOrigin, $response): ResponseInterface {
                $this->assertSame('GET', $method);
                $this->assertSame("$allowedOrigin/foo?bar=baz", $url);
                $this->assertSame(0, $options['max_redirects']);

                return $response;
            },
            ["$allowedOrigin/root-page-alias.html"],
        );

        $response = $client->request('GET', "$allowedOrigin/foo?bar=baz", ['resolve' => $resolve]);
        $this->assertInstanceOf(AsyncResponse::class, $response);
        $this->assertSame('response', $response->getContent());

        foreach ($disallowedUrls as $disallowedUrl) {
            try {
                $client->request('GET', "$disallowedUrl/foo?bar=baz", ['resolve' => $resolve]);
            } catch (TransportException $exception) {
                $this->assertStringMatchesFormat('Host "%s" is blocked%s', $exception->getMessage());
                continue;
            }

            $this->fail(\sprintf('Disallowed URL "%s" should be blocked.', $disallowedUrl));
        }

        $client = $this->createClient();

        $this->expectException(TransportException::class);
        $this->expectExceptionMessageMatches('/^Host ".*" is blocked/');

        $client->request('GET', "$allowedOrigin/foo?bar=baz", ['resolve' => $resolve]);
    }

    public static function getInternalRequests(): iterable
    {
        yield [
            'https://contao.wip',
            ['http://contao.wip', 'http://contao.wip:443', 'http://contao.wip:8080', 'https://contao.wip:8080', 'https://subdomain.contao.wip'],
        ];

        yield [
            'https://contao.wip:8080',
            ['http://contao.wip', 'http://contao.wip:443', 'http://contao.wip:8080', 'https://contao.wip', 'https://subdomain.contao.wip'],
        ];

        yield [
            'https://localhost',
            ['https://127.0.0.1', 'http://localhost', 'http://localhost:443', 'http://localhost:8080', 'https://localhost:8080', 'https://subdomain.localhost'],
        ];

        yield [
            'https://127.0.0.1',
            ['http://127.0.0.1', 'http://127.0.0.1:443', 'http://127.0.0.1:8080', 'https://127.0.0.1:8080', 'https://127.1'],
        ];

        yield [
            'https://127.0.0.1:8080',
            ['http://127.0.0.1', 'http://127.0.0.1:443', 'http://127.0.0.1:8080', 'https://127.0.0.1', 'https://127.1'],
        ];

        yield [
            'https://[::1]',
            ['http://[::1]', 'http://[::1]:443', 'http://[::1]:8080', 'https://[::1]:8080', 'https://[0:0:0:0:0:0:0:1]'],
        ];

        yield [
            'https://[::1]:8080',
            ['http://[::1]', 'http://[::1]:443', 'http://[::1]:8080', 'https://[::1]', 'https://[0:0:0:0:0:0:0:1]'],
        ];
    }

    #[DataProvider('getRedirectedRequests')]
    public function testRedirectedRequests(array $allowedOrigins, array $redirectUrls, bool $shouldSucceed): void
    {
        $resolve = ['example.com' => '172.66.147.243'];

        foreach ($allowedOrigins as $allowedOrigin) {
            $resolve[parse_url($allowedOrigin, PHP_URL_HOST)] = '127.0.0.1';
        }

        $client = $this->createClient(
            function (string $method, string $url, array $options) use ($redirectUrls): MockResponse {
                $this->assertSame('GET', $method);
                $this->assertContains($url, $redirectUrls);
                $this->assertSame(0, $options['max_redirects']);

                $redirectIndex = array_search($url, $redirectUrls, true);

                if ($redirectIndex === array_key_last($redirectUrls)) {
                    return new MockResponse('response');
                }

                return new MockResponse('redirect', [
                    'http_code' => 302,
                    'redirect_url' => $redirectUrls[$redirectIndex + 1],
                    'response_headers' => ['Location' => $redirectUrls[$redirectIndex + 1]],
                ]);
            },
            array_map(
                static fn ($origin) => "$origin/root-page-alias.html",
                $allowedOrigins,
            ),
        );

        $response = $client->request('GET', $redirectUrls[0], ['resolve' => $resolve]);
        $this->assertInstanceOf(AsyncResponse::class, $response);

        if (!$shouldSucceed) {
            $this->expectException(TransportException::class);
            $this->expectExceptionMessageMatches('/^Host ".*" is blocked/');
        }

        $this->assertSame('response', $response->getContent());
    }

    public static function getRedirectedRequests(): iterable
    {
        yield 'Internal redirect' => [
            ['https://contao.wip'],
            ['https://contao.wip/feed.xml', 'https://contao.wip/en/feed.xml'],
            true,
        ];

        yield 'Internal redirects cross-protocol' => [
            ['http://contao.wip', 'https://contao.wip'],
            ['http://contao.wip/feed.xml', 'https://contao.wip/feed.xml', 'https://contao.wip/en/feed.xml'],
            true,
        ];

        yield 'Redirect external to internal to external' => [
            ['https://127.0.0.1:8080'],
            ['https://example.com/foo', 'https://127.0.0.1:8080/bar', 'https://example.com/baz'],
            true,
        ];

        yield 'Redirect internal to external to internal' => [
            ['https://127.0.0.1:8080'],
            ['https://127.0.0.1:8080/foo', 'https://example.com/bar', 'https://127.0.0.1:8080/baz'],
            true,
        ];

        yield 'Disallowed redirect cross-port' => [
            ['https://127.0.0.1:8080'],
            ['https://127.0.0.1:8080/foo', 'https://127.0.0.1/foo'],
            false,
        ];

        yield 'Disallowed redirect cross-protocol' => [
            ['https://contao.wip'],
            ['https://contao.wip/foo', 'http://contao.wip/foo'],
            false,
        ];

        yield 'Disallowed redirect external to internal' => [
            ['https://contao.wip'],
            ['https://example.com/foo', 'https://127.0.0.1/foo'],
            false,
        ];

        yield 'Disallowed redirect internal to external to internal' => [
            ['https://contao.wip'],
            ['https://contao.wip/foo', 'https://example.com/foo', 'https://127.0.0.1/foo'],
            false,
        ];

        yield 'Disallowed redirect internal to external to internal to external to internal' => [
            ['https://contao1.wip', 'https://contao2.wip'],
            ['https://contao1.wip/foo', 'https://example.com/foo1', 'https://contao2.wip/foo', 'https://example.com/foo2', 'https://127.0.0.1/foo'],
            false,
        ];

        yield 'Disallowed redirect internal to internal to internal cross-port' => [
            ['https://127.0.0.1:8080', 'https://127.0.0.1'],
            ['https://127.0.0.1:8080/foo', 'https://127.0.0.1/foo', 'https://127.0.0.1:3306/foo'],
            false,
        ];
    }

    public function testRedirectToAnotherOriginDropsDefaultCredentials(): void
    {
        $requests = [];

        $mockClient = new MockHttpClient(
            static function (string $method, string $url, array $options) use (&$requests) {
                $requests[] = [$url, $options['normalized_headers']['authorization'][0] ?? null, $options['normalized_headers']['cookie'][0] ?? null, $options['auth_ntlm'] ?? null];

                return match (\count($requests) % 4) {
                    1 => new MockResponse('', ['http_code' => 302, 'redirect_url' => 'https://104.26.14.6/same-origin']),
                    2 => new MockResponse('', ['http_code' => 302, 'redirect_url' => 'https://104.26.14.7/other-origin']),
                    3 => new MockResponse('', ['http_code' => 302, 'redirect_url' => 'https://104.26.14.6/back']),
                    default => new MockResponse('OK'),
                };
            },
        );

        $client = $this->createExternalClient($mockClient->withOptions([
            'auth_basic' => 'foo:bar',
            'headers' => ['Cookie' => 'a=b'],
            'auth_ntlm' => 'foo:bar',
        ]));
        $client->request('GET', 'https://104.26.14.6/')->getContent();

        $client = $this->createExternalClient($mockClient)->withOptions([
            'auth_bearer' => 'foo',
            'headers' => ['Cookie' => 'a=b'],
        ]);
        $client->request('GET', 'https://104.26.14.6/')->getContent();

        $client = $this->createExternalClient(new TraceableHttpClient($mockClient->withOptions(['headers' => ['Authorization' => 'Bearer foo']])));
        $client->request('GET', 'https://104.26.14.6/', ['auth_ntlm' => 'foo:bar'])->getContent();

        $this->assertSame(
            [
                ['https://104.26.14.6/', 'Authorization: Basic Zm9vOmJhcg==', 'Cookie: a=b', 'foo:bar'],
                ['https://104.26.14.6/same-origin', 'Authorization: Basic Zm9vOmJhcg==', 'Cookie: a=b', 'foo:bar'],
                ['https://104.26.14.7/other-origin', null, null, null],
                ['https://104.26.14.6/back', 'Authorization: Basic Zm9vOmJhcg==', 'Cookie: a=b', 'foo:bar'],
                ['https://104.26.14.6/', 'Authorization: Bearer foo', 'Cookie: a=b', null],
                ['https://104.26.14.6/same-origin', 'Authorization: Bearer foo', 'Cookie: a=b', null],
                ['https://104.26.14.7/other-origin', null, null, null],
                ['https://104.26.14.6/back', 'Authorization: Bearer foo', 'Cookie: a=b', null],
                ['https://104.26.14.6/', 'Authorization: Bearer foo', null, 'foo:bar'],
                ['https://104.26.14.6/same-origin', 'Authorization: Bearer foo', null, 'foo:bar'],
                ['https://104.26.14.7/other-origin', null, null, null],
                ['https://104.26.14.6/back', 'Authorization: Bearer foo', null, 'foo:bar'],
            ],
            $requests,
        );
    }

    public function testRedirectToAnotherOriginDropsDefaultCredentialsBehindOtherDecorators(): void
    {
        $requests = [];

        $mockClient = new MockHttpClient(
            static function (string $method, string $url, array $options) use (&$requests) {
                $requests[] = [$url, $options['normalized_headers']['authorization'][0] ?? null, $options['normalized_headers']['cookie'][0] ?? null, $options['auth_ntlm'] ?? null];

                return 1 === \count($requests) % 2 ? new MockResponse('', ['http_code' => 302, 'redirect_url' => 'https://104.26.14.7/other-origin']) : new MockResponse('OK');
            },
        );

        $mockClient = $mockClient->withOptions([
            'auth_bearer' => 'foo',
            'headers' => ['Cookie' => 'a=b'],
            'auth_ntlm' => 'foo:bar',
        ]);

        $decorators = [
            new ScopingHttpClient($mockClient, ['https://104\.26\.14\.7/' => ['headers' => ['X-Scope' => 'b']]]),
            new CachingHttpClient($mockClient, $this->createStub(TagAwareCacheInterface::class)),
            $this->createExternalClient($mockClient),
            $this->createExternalClient(new ScopingHttpClient($mockClient, ['https://104\.26\.14\.7/' => []])),
        ];

        foreach ($decorators as $decorator) {
            $client = $this->createExternalClient($decorator);
            $client->request('GET', 'https://104.26.14.6/', ['extra' => ['no_cache' => true]])->getContent();
        }

        $this->assertSame(
            array_merge(...array_fill(
                0,
                4,
                [
                    ['https://104.26.14.6/', 'Authorization: Bearer foo', 'Cookie: a=b', 'foo:bar'],
                    ['https://104.26.14.7/other-origin', null, null, null],
                ],
            )),
            $requests,
        );
    }

    public function testDecoratedClientAppliesItsDefaultOptions(): void
    {
        $requests = [];

        $mockClient = new MockHttpClient(
            static function (string $method, string $url, array $options) use (&$requests) {
                $requests[] = [$url, $options['cafile'] ?? null, $options['proxy'] ?? null, $options['timeout'], $options['max_redirects'], $options['normalized_headers']['accept']];

                return 1 === \count($requests) % 2 ? new MockResponse('', ['http_code' => 302, 'redirect_url' => 'https://104.26.14.7/']) : new MockResponse('OK');
            },
        );

        $client = $this->createExternalClient($mockClient->withOptions([
            'cafile' => '/path/to/ca.pem',
            'proxy' => 'http://proxy.example:3128',
            'timeout' => 7,
            'headers' => ['Accept' => 'application/json'],
        ]));
        $client->request('GET', 'https://104.26.14.6/')->getContent();

        $client = $this->createExternalClient(ScopingHttpClient::forBaseUri($mockClient, 'https://104.26.14.6/', ['cafile' => '/path/to/ca.pem']));
        $client->request('GET', 'https://104.26.14.6/')->getContent();

        $progress = false;

        $client = $this->createExternalClient($mockClient)->withOptions([
            'max_redirects' => 0,
            'user_data' => 'foo',
            'on_progress' => static function () use (&$progress): void { $progress = true; },
        ]);

        $response = $client->request('GET', 'https://104.26.14.6/');
        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('foo', $response->getInfo('user_data'));
        $this->assertTrue($progress);

        $this->assertSame(
            [
                ['https://104.26.14.6/', '/path/to/ca.pem', 'http://proxy.example:3128', 7.0, 0, ['Accept: application/json']],
                ['https://104.26.14.7/', '/path/to/ca.pem', 'http://proxy.example:3128', 7.0, 0, ['Accept: application/json']],
                ['https://104.26.14.6/', '/path/to/ca.pem', null, (float) \ini_get('default_socket_timeout'), 0, ['Accept: */*']],
                ['https://104.26.14.7/', null, null, (float) \ini_get('default_socket_timeout'), 0, ['Accept: */*']],
                ['https://104.26.14.6/', null, null, (float) \ini_get('default_socket_timeout'), 0, ['Accept: */*']],
            ],
            $requests,
        );
    }

    public function testRedirectBetweenAllowedOriginsDropsCredentials(): void
    {
        $requests = [];

        $client = $this->createClient(
            static function (string $method, string $url, array $options) use (&$requests): MockResponse {
                $requests[] = $options['normalized_headers'];

                return 1 === \count($requests) ? new MockResponse('', ['http_code' => 302, 'redirect_url' => 'http://127.0.0.1/']) : new MockResponse('OK');
            },
            ['https://127.0.0.1/', 'http://127.0.0.1/'],
        );
        $client->request('GET', 'https://127.0.0.1/', ['auth_bearer' => 'secret', 'headers' => ['Cookie' => 'a=b']])->getContent();

        $this->assertSame(['Authorization: Bearer secret'], $requests[0]['authorization']);
        $this->assertSame(['Cookie: a=b'], $requests[0]['cookie']);
        $this->assertEmpty($requests[1]['authorization'] ?? []);
        $this->assertEmpty($requests[1]['cookie'] ?? []);
    }

    public function testRedirectDoesNotRepeatQueryOption(): void
    {
        $urls = [];

        $client = $this->createClient(
            static function (string $method, string $url) use (&$urls): MockResponse {
                $urls[] = $url;

                return 1 === \count($urls) ? new MockResponse('', ['http_code' => 302, 'redirect_url' => 'https://104.26.14.6/target?new=value']) : new MockResponse('OK');
            },
            expectInternalRequests: false,
        );
        $client->request('GET', 'https://104.26.14.6/', ['query' => ['original' => 'value']])->getContent();

        $this->assertSame(['https://104.26.14.6/?original=value', 'https://104.26.14.6/target?new=value'], $urls);
    }

    #[DataProvider('getBodyRedirectStatusCodes')]
    public function testRedirectSendsStreamBodyAgain(int $statusCode): void
    {
        $body = fopen('php://temp', 'r+');
        fwrite($body, 'skipped foo=0123456789');
        fseek($body, 8);

        $requests = 0;

        $client = $this->createClient(
            function (string $method, string $url, array $options) use (&$requests, $statusCode): MockResponse {
                $this->assertSame('POST', $method);
                $this->assertSame('foo=0123456789', stream_get_contents($options['body']));

                return 1 === ++$requests ? new MockResponse('', ['http_code' => $statusCode, 'redirect_url' => 'https://104.26.14.6/target']) : new MockResponse('OK');
            },
            expectInternalRequests: false,
        );

        try {
            $this->assertSame('OK', $client->request('POST', 'https://104.26.14.6/', ['body' => $body])->getContent());
            $this->assertSame(2, $requests);
        } finally {
            fclose($body);
        }
    }

    public static function getBodyRedirectStatusCodes(): iterable
    {
        yield [307];
        yield [308];
    }

    private function createExternalClient(HttpClientInterface $client): NoPrivateNetworkExceptRootPagesHttpClient
    {
        return $this->createClient($client, expectInternalRequests: false);
    }

    private function createClient(\Closure|HttpClientInterface|null $responseFactory = null, array $rootPageUrls = [], bool $expectInternalRequests = true): NoPrivateNetworkExceptRootPagesHttpClient
    {
        $pages = new Collection(
            array_map(
                fn ($url) => $this->createClassWithPropertiesStub(PageModel::class, ['_test_url' => $url]),
                $rootPageUrls,
            ),
            'tl_page',
        );

        $pageAdapter = $this->createAdapterMock(['findPublishedRootPages']);
        $pageAdapter
            ->expects($this->exactly((int) $expectInternalRequests))
            ->method('findPublishedRootPages')
            ->willReturn($pages)
        ;

        $framework = $this->createContaoFrameworkStub([
            PageModel::class => $pageAdapter,
        ]);

        $urlGenerator = $this->createMock(ContentUrlGenerator::class);
        $urlGenerator
            ->expects($this->exactly(\count($pages)))
            ->method('generate')
            ->willReturnCallback(static fn ($page) => $page->_test_url)
        ;

        return new NoPrivateNetworkExceptRootPagesHttpClient(
            $responseFactory instanceof HttpClientInterface ? $responseFactory : new MockHttpClient($responseFactory),
            $framework,
            $urlGenerator,
        );
    }
}
