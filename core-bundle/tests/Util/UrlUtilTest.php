<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Util;

use Contao\CoreBundle\Tests\TestCase;
use Contao\CoreBundle\Util\UrlUtil;
use Nyholm\Psr7\Uri;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\UriInterface;
use Symfony\Component\HttpFoundation\Request;

class UrlUtilTest extends TestCase
{
    #[DataProvider('pathAbsoluteProvider')]
    public function testMakeAbsolutePath(string $url, UriInterface|string|null $base, string $expected): void
    {
        $this->assertSame($expected, UrlUtil::makeAbsolutePath($url, $base));
    }

    public function testMakeAbsolutePathWithoutBase(): void
    {
        $this->assertSame('/foo', UrlUtil::makeAbsolutePath('https://other.example/foo'));
        $this->assertSame('/foo', UrlUtil::makeAbsolutePath(new Uri('https://other.example/foo')));
    }

    public function testMakeAbsolutePathWithEmptyUrl(): void
    {
        $this->assertSame('/', UrlUtil::makeAbsolutePath(''));
        $this->assertSame('/', UrlUtil::makeAbsolutePath('', query: ''));
        $this->assertSame('/?page=2', UrlUtil::makeAbsolutePath('', query: ['page' => 2]));
        $this->assertSame('/dir/page?old=1', UrlUtil::makeAbsolutePath('', '/dir/page?old=1'));
    }

    public static function pathAbsoluteProvider(): iterable
    {
        yield ['https://example.com/foo?b=2&a=1#bar', 'https://example.com/current', '/foo?b=2&a=1#bar'];
        yield ['https://example.com', 'https://example.com/', '/'];
        yield ['https://example.com:443/foo', 'https://example.com/', '/foo'];
        yield ['https://example.com//evil.example/', 'https://example.com/', '/.//evil.example/'];
        yield ['https://example.com/javascript:x', 'https://example.com/', '/javascript:x'];
        yield ['https://example.com/https://evil.example/', 'https://example.com/', '/https://evil.example/'];
        yield ['https://other.example/foo', 'https://example.com/', 'https://other.example/foo'];
        yield ['http://example.com/foo', 'https://example.com/', 'http://example.com/foo'];
        yield ['https://example.com:8443/foo', 'https://example.com/', 'https://example.com:8443/foo'];
        yield ['https://user:pass@example.com/foo', 'https://example.com/', '/foo'];
        yield ['/foo?b=2&a=1#bar', 'https://example.com/current', '/foo?b=2&a=1#bar'];
        yield ['//foo?b=2&a=1#bar', 'https://example.com/current', '/?b=2&a=1#bar'];
        yield ['/example.com/foo?b=2&a=1#bar', 'https://example.com/current', '/example.com/foo?b=2&a=1#bar'];
        yield ['//example.com/foo?b=2&a=1#bar', 'https://example.com/current', '/foo?b=2&a=1#bar'];
        yield ['https://other.example/foo', null, '/foo'];
        yield ['https://example.com/bar', '/foo', '/bar'];
        yield ['https://example.com/bar?x=1#fragment', '', '/bar?x=1#fragment'];
        yield ['https://example.com/bar', '//other.example/foo', '/bar'];
        yield ['https://example.com/bar', 'https:/foo', '/bar'];
        yield ['https:/bar', 'https://example.com/foo', '/bar'];
        yield ['mailto:mail@example.com', 'https://example.com/foo', '/mail@example.com'];
        yield ['https://user:pass@other.example/bar', 'https://example.com/foo', 'https://user:pass@other.example/bar'];
        yield ['foo', 'https://example.com/dir/page', '/dir/foo'];
        yield ['./foo', 'https://example.com/dir/page', '/dir/foo'];
        yield ['../foo', 'https://example.com/dir/page', '/foo'];
        yield ['foo', 'https://example.com/dir/', '/dir/foo'];
        yield ['foo', new Uri('https://example.com/dir/page'), '/dir/foo'];
        yield ['', 'https://example.com/dir/page?old=1#old', '/dir/page?old=1'];
        yield ['#new', 'https://example.com//dir/page?old=1', '/.//dir/page?old=1#new'];
        yield ['?new=1', 'https://example.com/dir/page?old=1', '/dir/page?new=1'];
        yield ['/foo', 'https://example.com/dir/page?old=1', '/foo'];
        yield ['//other.example/foo', 'https://example.com/dir/page', '/foo'];
        yield ['//other.example', 'https://example.com/dir/page?old=1', '/'];
        yield ['https://example.com//foo', 'https://example.com/dir/page', '/.//foo'];
        yield ['foo', '/dir/page', '/dir/foo'];
        yield ['foo?bar#baz', null, '/foo?bar#baz'];
        yield ['', null, '/'];
        yield ['?bar#baz', null, '/?bar#baz'];
        yield ['https://example.com//foo', null, '/.//foo'];
        yield ['https://user:pass@example.com/foo', null, '/foo'];
    }

    public function testMakeAbsolutePathWithRequests(): void
    {
        $request = new Request(server: ['HTTP_HOST' => 'example.com', 'REQUEST_URI' => 'foo:https://evil.example/']);

        $this->assertSame('/https://evil.example/', UrlUtil::makeAbsolutePath($request, $request));
        $this->assertSame('/https://evil.example/', UrlUtil::makeAbsolutePath($request));
        $this->assertSame('/directory/foo', UrlUtil::makeAbsolutePath('foo', Request::create('https://example.com/directory/page')));
        $this->assertSame('http://example.com/https://evil.example/', UrlUtil::makeAbsolutePath($request, new Uri('https://other.example/')));
    }

    #[DataProvider('pathAbsoluteQueryProvider')]
    public function testMakeAbsolutePathWithQuery(string $url, array|string|null $query, string $expected): void
    {
        $this->assertSame($expected, UrlUtil::makeAbsolutePath($url, 'https://example.com/dir/page?old=1', $query));
    }

    public static function pathAbsoluteQueryProvider(): iterable
    {
        yield ['foo?b=2&a=1#fragment', null, '/dir/foo?b=2&a=1#fragment'];
        yield ['foo?old=1#fragment', 'b=2&a=%2f', '/dir/foo?b=2&a=%2f#fragment'];
        yield ['foo?old=1#fragment', ['search' => 'a b&c', 'filter' => ['x']], '/dir/foo?search=a%20b%26c&filter%5B0%5D=x#fragment'];
        yield ['foo?old=1#fragment', '', '/dir/foo#fragment'];
        yield ['foo?old=1#fragment', [], '/dir/foo#fragment'];
        yield ['#fragment', [], '/dir/page#fragment'];
        yield ['https://other.example/foo?old=1#fragment', ['new' => 2], 'https://other.example/foo?new=2#fragment'];
        yield ['https://example.com//foo?old=1', ['new' => 2], '/.//foo?new=2'];
    }

    #[DataProvider('getMakeAbsolute')]
    public function testMakeAbsolute(string $url, string $base, string $expected): void
    {
        $this->assertSame($expected, UrlUtil::makeAbsolute($url, $base));
    }

    public static function getMakeAbsolute(): iterable
    {
        $fullUrl = 'https://user:pass@host:123/path/file?query#fragment';

        yield ['', $fullUrl, 'https://user:pass@host:123/path/file?query'];
        yield ['#foo', $fullUrl, 'https://user:pass@host:123/path/file?query#foo'];
        yield ['?foo', $fullUrl, 'https://user:pass@host:123/path/file?foo'];
        yield ['?foo#bar', $fullUrl, 'https://user:pass@host:123/path/file?foo#bar'];
        yield ['/foo', $fullUrl, 'https://user:pass@host:123/foo'];
        yield ['/foo?bar', $fullUrl, 'https://user:pass@host:123/foo?bar'];
        yield ['/foo?bar#baz', $fullUrl, 'https://user:pass@host:123/foo?bar#baz'];
        yield ['foo', $fullUrl, 'https://user:pass@host:123/path/foo'];
        yield ['foo?bar', $fullUrl, 'https://user:pass@host:123/path/foo?bar'];
        yield ['foo?bar#baz', $fullUrl, 'https://user:pass@host:123/path/foo?bar#baz'];
        yield ['./foo', $fullUrl, 'https://user:pass@host:123/path/foo'];
        yield ['./foo/../bar', $fullUrl, 'https://user:pass@host:123/path/bar'];
        yield ['../foo', $fullUrl, 'https://user:pass@host:123/foo'];
        yield ['https://example.com', $fullUrl, 'https://example.com/'];
        yield ['http://example.com', $fullUrl, 'http://example.com/'];
        yield ['//example.com', $fullUrl, 'https://example.com/'];
        yield ['foo', 'https://example.com/path/file/', 'https://example.com/path/file/foo'];
        yield ['../foo', 'https://example.com/', 'https://example.com/foo'];
        yield ['../foo', 'https://example.com', 'https://example.com/foo'];
        yield ['foo', '//example.com/path/file', '//example.com/path/foo'];
        yield ['foo', '/c413/public/', '/c413/public/foo'];
        yield ['../foo', '/c413/public/', '/c413/foo'];
        yield ['?foo', '/c413/public/', '/c413/public/?foo'];
        yield ['#foo', '/c413/public/', '/c413/public/#foo'];
        yield ['foo', '', '/foo'];
        yield ['../foo', '', '/foo'];
        yield ['?foo', '', '/?foo'];
        yield ['#foo', '', '/#foo'];
        yield ['HTTPS://example.com', '', 'https://example.com/'];
        yield ['', 'HTTPS://example.com', 'https://example.com/'];
        yield ['mailto:mail@example.com?subject=hi', '', 'mailto:mail@example.com?subject=hi'];
        yield ['tel:+1234-56789', '', 'tel:+1234-56789'];
        yield ['data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', '', 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'];
    }

    public function testFailsForRelativeBasePath(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        UrlUtil::makeAbsolute('foo', 'path/foo');
    }

    public function testHandlesPunycodeDomains(): void
    {
        $this->assertSame('https://fööbar.de/foo', UrlUtil::makeAbsolute('/foo', 'https://fööbar.de/'));
        $this->assertSame('https://xn--fbar-5qaa.de/foo', UrlUtil::makeAbsolute('/foo', 'https://xn--fbar-5qaa.de/'));
    }

    #[DataProvider('normalizePathAndQueryProvider')]
    public function testNormalizePathAndQuery(string $url, string $expected): void
    {
        $actual = UrlUtil::getNormalizePathAndQuery($url);

        $this->assertSame($expected, $actual);
    }

    public static function normalizePathAndQueryProvider(): iterable
    {
        yield [
            '/foo/bar',
            '/foo/bar',
        ];

        yield [
            '/foo/bar?bar=baz',
            '/foo/bar?bar=baz',
        ];

        yield [
            '/foo/bar?foo=bar&bar=baz',
            '/foo/bar?bar=baz&foo=bar',
        ];

        yield [
            '/foo/bar?foo=bar&rt=1234',
            '/foo/bar?foo=bar',
        ];

        yield [
            '/foo/bar?foo=bar&ref=1234',
            '/foo/bar?foo=bar',
        ];

        yield [
            '/foo/bar?foo=bar&revise=1234',
            '/foo/bar?foo=bar',
        ];

        yield [
            '/foo/bar?bar=baz&rt=1&ref=2&revise=3',
            '/foo/bar?bar=baz',
        ];
    }

    #[DataProvider('mergeQueryIfMissingProvider')]
    public function testMergeQueryIfMissing(UriInterface|string $uri, string $queryToAdd, string $expected): void
    {
        $actual = UrlUtil::mergeQueryIfMissing($uri, $queryToAdd);
        $this->assertSame($expected, (string) $actual);
    }

    public static function mergeQueryIfMissingProvider(): iterable
    {
        yield 'Adds query to url without query' => [
            'https://example.com/path',
            'a=1',
            'https://example.com/path?a=1',
        ];

        yield 'Strips leading question mark' => [
            'https://example.com/path',
            '?a=1',
            'https://example.com/path?a=1',
        ];

        yield 'Strips leading ampersand' => [
            'https://example.com/path',
            '&a=1',
            'https://example.com/path?a=1',
        ];

        yield 'Empty queryToAdd does not change url (empty string)' => [
            'https://example.com/path?a=1',
            '',
            'https://example.com/path?a=1',
        ];

        yield 'Empty queryToAdd does not change url (just ?)' => [
            'https://example.com/path?a=1',
            '?',
            'https://example.com/path?a=1',
        ];

        yield 'Empty queryToAdd does not change url (just &)' => [
            'https://example.com/path?a=1',
            '&',
            'https://example.com/path?a=1',
        ];

        yield 'Adds only missing keys' => [
            'https://example.com/path?a=1',
            'a=999&b=2',
            'https://example.com/path?a=1&b=2',
        ];

        yield 'Adds multiple keys when none exist' => [
            'https://example.com/path',
            'a=1&b=2',
            'https://example.com/path?a=1&b=2',
        ];

        yield 'Keeps existing key order and appends new keys' => [
            'https://example.com/path?b=2&a=1',
            'c=3&a=999',
            'https://example.com/path?b=2&a=1&c=3',
        ];

        yield 'Accepts UriInterface input' => [
            new Uri('https://example.com/path?a=1'),
            'b=2',
            'https://example.com/path?a=1&b=2',
        ];

        yield 'Preserves fragment' => [
            'https://example.com/path?a=1#fragment',
            'b=2',
            'https://example.com/path?a=1&b=2#fragment',
        ];

        yield 'Uses RFC3986 encoding' => [
            'https://example.com/path',
            'q=hello world',
            'https://example.com/path?q=hello%20world',
        ];

        yield 'No query remains no query' => [
            'https://example.com/path',
            '',
            'https://example.com/path',
        ];
    }
}
