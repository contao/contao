<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Util;

use Nyholm\Psr7\Uri;
use Psr\Http\Message\UriInterface;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\HttpFoundation\Request;

class UrlUtil
{
    /**
     * Converts a URL to a path-absolute reference, resolving relative paths against
     * the base. A full URL is returned only if both URLs have a scheme and host and
     * their origins differ. All other URLs yield a path.
     *
     * @param array<string|int, mixed>|string|null $query Replaces the query; null preserves it
     */
    public static function makeAbsolutePath(Request|UriInterface|string $url, Request|UriInterface|string|null $base = null, array|string|null $query = null): string
    {
        $url = $url instanceof Request ? $url->getUri() : $url;
        $url = $url instanceof UriInterface ? $url : new Uri($url);

        $base = $base instanceof Request ? $base->getUri() : $base;
        $base = null === $base || $base instanceof UriInterface ? $base : new Uri($base);

        // Nyholm's getPath() collapses leading slashes even when an authority is present.
        $path = parse_url((string) $url, PHP_URL_PATH) ?? '';

        if ('' === $url->getScheme() && '' === $url->getAuthority() && $base) {
            $basePath = parse_url((string) $base, PHP_URL_PATH) ?: '/';

            if ('' === $path) {
                $path = $basePath;

                if ('' === $url->getQuery()) {
                    $url = $url->withQuery($base->getQuery());
                }
            } elseif (!str_starts_with($path, '/')) {
                $path = Path::makeAbsolute($path, preg_replace('([^/]+$)', '', $basePath) ?: '/');
            }
        }

        if (null !== $query) {
            $url = $url->withQuery(\is_array($query) ? http_build_query($query, '', '&', PHP_QUERY_RFC3986) : $query);
        }

        // Only ever return a full URL if both URLs have a scheme and host and their
        // origins differ.
        if (
            $base
            && '' !== $url->getScheme()
            && '' !== $url->getHost()
            && '' !== $base->getScheme()
            && '' !== $base->getHost()
            && ($url->getScheme() !== $base->getScheme() || $url->getHost() !== $base->getHost() || $url->getPort() !== $base->getPort())
        ) {
            return (string) $url;
        }

        if (!str_starts_with($path, '/')) {
            $path = '/'.$path;
        }

        /**
         * Removing the authority must not turn a path into a network-path reference.
         *
         * @see https://url.spec.whatwg.org/#url-serializing
         */
        if (str_starts_with($path, '//')) {
            $path = '/.'.$path;
        }

        return $path.('' !== $url->getQuery() ? '?'.$url->getQuery() : '').('' !== $url->getFragment() ? '#'.$url->getFragment() : '');
    }

    /**
     * Creates an absolute URL from the given relative and base URL according to the
     * URL standard.
     *
     * @see https://url.spec.whatwg.org/#concept-basic-url-parser
     *
     * @param string $relativeUrl Any valid URL, relative or absolute
     * @param string $baseUrl     Domain-relative (starts with a slash) or absolute URL
     */
    public static function makeAbsolute(string $relativeUrl, string $baseUrl): string
    {
        $relative = new Uri($relativeUrl);

        if ('' !== $relative->getScheme()) {
            return (string) $relative->withPath($relative->getPath() ?: '/');
        }

        $base = new Uri($baseUrl);

        if ('' !== $relative->getAuthority()) {
            return (string) $relative->withScheme($base->getScheme())->withPath($relative->getPath() ?: '/');
        }

        $path = $relative->getPath() ?: '/';
        $query = $relative->getQuery();

        if ('' === $relative->getPath()) {
            $path = $base->getPath() ?: '/';

            if ('' === $relative->getQuery()) {
                $query = $base->getQuery();
            }
        } elseif (!str_starts_with($relative->getPath(), '/')) {
            $path = Path::makeAbsolute($relative->getPath(), preg_replace('([^/]+$)', '', $base->getPath()) ?: '/');
        }

        return (string) $base->withPath($path)->withQuery($query)->withFragment($relative->getFragment());
    }

    public static function mergeQueryIfMissing(UriInterface|string $uri, string $queryToAdd): UriInterface
    {
        $uri = $uri instanceof UriInterface ? $uri : new Uri($uri);

        $existing = [];
        $existingQueryString = $uri->getQuery();

        if ('' !== $existingQueryString) {
            parse_str($existingQueryString, $existing);
        }

        $toAdd = [];
        $queryToAdd = ltrim($queryToAdd, '?&');

        if ('' !== $queryToAdd) {
            parse_str($queryToAdd, $toAdd);
        }

        // Add only missing keys
        foreach ($toAdd as $k => $v) {
            if (!\array_key_exists($k, $existing)) {
                $existing[$k] = $v;
            }
        }

        $newQueryString = [] === $existing ? '' : http_build_query($existing, '', '&', PHP_QUERY_RFC3986);

        return $uri->withQuery($newQueryString);
    }

    public static function getNormalizePathAndQuery(string $url): string
    {
        $uri = new Uri($url);

        if ($qs = $uri->getQuery()) {
            parse_str($qs, $pairs);
            ksort($pairs);

            unset($pairs['rt'], $pairs['ref'], $pairs['revise']);

            if ([] !== $pairs) {
                $qs = '?'.http_build_query($pairs, '', '&', PHP_QUERY_RFC3986);
            }
        }

        return $uri->getPath().$qs;
    }
}
