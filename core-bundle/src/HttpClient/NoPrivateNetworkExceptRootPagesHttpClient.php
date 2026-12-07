<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\HttpClient;

use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Routing\ContentUrlGenerator;
use Contao\PageModel;
use Nyholm\Psr7\Uri;
use Symfony\Component\HttpClient\AsyncDecoratorTrait;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\HttpClientTrait;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Component\HttpClient\Response\AsyncContext;
use Symfony\Component\HttpClient\Response\AsyncResponse;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\HttpClient\ChunkInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Based on Symfonys NoPrivateNetworkHttpClient.
 *
 * Behind an HTTP proxy, the proxy resolves the hosts of the requests itself, so
 * it must block private destinations on its own.
 *
 * @see NoPrivateNetworkHttpClient
 */
final class NoPrivateNetworkExceptRootPagesHttpClient implements HttpClientInterface, ResetInterface
{
    use AsyncDecoratorTrait;
    use HttpClientTrait;

    private array $defaultOptions = self::OPTIONS_DEFAULTS;

    private array $configuredOptions = [];

    private array $noAuthOptions = ['auth_basic' => null, 'auth_bearer' => null];

    /**
     * @var \ArrayObject<string, string>
     */
    private \ArrayObject $dnsCache;

    private array $websiteRootsCache = [];

    public function __construct(
        private HttpClientInterface $client,
        private readonly ContaoFramework $framework,
        private readonly ContentUrlGenerator $urlGenerator,
    ) {
        if (!class_exists(IpUtils::class)) {
            throw new \LogicException(\sprintf('You cannot use "%s" if the HttpFoundation component is not installed. Try running "composer require symfony/http-foundation".', self::class));
        }

        $this->dnsCache = new \ArrayObject();

        try {
            $client->withOptions(['auth_ntlm' => null]);
            $this->noAuthOptions['auth_ntlm'] = null;
        } catch (\InvalidArgumentException) {
            // The decorated client doesn't support NTLM
        }
    }

    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        $givenOptions = $options;
        [$url, $options] = self::prepareRequest($method, $url, $options, $this->defaultOptions, true);

        // Pass only the options given to this decorator and the ones it needs, so that
        // the decorated client applies its default options to the others
        $options = array_intersect_key($options, $givenOptions + $this->configuredOptions + ['headers' => true, 'normalized_headers' => true, 'body' => true, 'resolve' => true, 'max_redirects' => true]);

        if (!isset(self::normalizeHeaders($givenOptions['headers'] ?? [])['accept'])) {
            unset($options['normalized_headers']['accept']);

            $options['headers'] = array_merge([], ...array_values($options['normalized_headers']));
        }

        $redirectHeaders = parse_url($url['authority']);
        $redirectHeaders['scheme'] = $url['scheme'];

        $host = $redirectHeaders['host'];
        $url = implode('', $url);
        $dnsCache = $this->dnsCache;

        $ip = self::dnsResolve($dnsCache, $host, $options);
        $this->ipCheck($ip, $host, $url);

        $onProgress = $options['on_progress'] ?? null;

        $options['on_progress'] = function (int $dlNow, int $dlSize, array $info) use ($onProgress): void {
            static $lastPrimaryIpUrl = '';

            if (!empty($info['primary_ip']) && $info['primary_ip']."\0".$info['url'] !== $lastPrimaryIpUrl) {
                $this->ipCheck($info['primary_ip'], null, $info['url']);

                $lastPrimaryIpUrl = $info['primary_ip']."\0".$info['url'];
            }

            null !== $onProgress && $onProgress($dlNow, $dlSize, $info);
        };

        if (0 >= $maxRedirects = $options['max_redirects']) {
            return new AsyncResponse($this->client, $method, $url, $options);
        }

        // $url already contains the query: it must not be added again to redirect targets
        unset($options['query']);

        $options['max_redirects'] = 0;
        $redirectHeaders['with_auth'] = $redirectHeaders['no_auth'] = $options['headers'];
        $bodyOffset = \is_resource($options['body']) && stream_get_meta_data($options['body'])['seekable'] ? ftell($options['body']) : false;

        if (isset($options['normalized_headers']['host']) || isset($options['normalized_headers']['authorization']) || isset($options['normalized_headers']['cookie'])) {
            $redirectHeaders['no_auth'] = array_filter($redirectHeaders['no_auth'], static fn ($h) => 0 !== stripos($h, 'Host:') && 0 !== stripos($h, 'Authorization:') && 0 !== stripos($h, 'Cookie:'));
        }

        $noAuthOptions = $this->noAuthOptions;

        return new AsyncResponse(
            $this->client,
            $method,
            $url,
            $options,
            function (ChunkInterface $chunk, AsyncContext $context) use (&$method, &$options, $maxRedirects, &$redirectHeaders, $noAuthOptions, $dnsCache, $bodyOffset): \Generator {
                if (null !== $chunk->getError() || $chunk->isTimeout() || !$chunk->isFirst()) {
                    yield $chunk;

                    return;
                }

                $statusCode = $context->getStatusCode();

                if ($statusCode < 300 || 400 <= $statusCode || null === $url = $context->getInfo('redirect_url')) {
                    $context->passthru();

                    yield $chunk;

                    return;
                }

                $host = (string) parse_url($url, PHP_URL_HOST);
                $ip = self::dnsResolve($dnsCache, $host, $options);
                $this->ipCheck($ip, $host, $url);

                // Do like curl and browsers: turn POST to GET on 301, 302 and 303
                if (303 === $statusCode || 'POST' === $method && \in_array($statusCode, [301, 302], true)) {
                    $method = 'HEAD' === $method ? 'HEAD' : 'GET';
                    unset($options['body'], $options['json']);

                    if (isset($options['normalized_headers']['content-length']) || isset($options['normalized_headers']['content-type']) || isset($options['normalized_headers']['transfer-encoding'])) {
                        $filterContentHeaders = static fn ($h) => 0 !== stripos($h, 'Content-Length:') && 0 !== stripos($h, 'Content-Type:') && 0 !== stripos($h, 'Transfer-Encoding:');
                        $options['headers'] = array_filter($options['headers'], $filterContentHeaders);

                        $redirectHeaders['no_auth'] = array_filter($redirectHeaders['no_auth'], $filterContentHeaders);
                        $redirectHeaders['with_auth'] = array_filter($redirectHeaders['with_auth'], $filterContentHeaders);
                    }
                } elseif (false !== $bodyOffset && isset($options['body'])) {
                    fseek($options['body'], $bodyOffset);
                }

                // Authorization and Cookie headers MUST NOT follow except for the initial
                // scheme, host and port
                $port = parse_url($url, PHP_URL_PORT);
                $sameOrigin = parse_url($url, PHP_URL_SCHEME).':' === $redirectHeaders['scheme'] && $redirectHeaders['host'] === $host && ($redirectHeaders['port'] ?? null) === $port;
                $options['headers'] = $sameOrigin ? $redirectHeaders['with_auth'] : $redirectHeaders['no_auth'];

                static $redirectCount = 0;
                $context->setInfo('redirect_count', ++$redirectCount);

                // The decorated client must not add its default credentials either
                $context->replaceRequest(
                    $method,
                    $url,
                    $sameOrigin ? $options : [
                        'headers' => $options['headers'] + ['Authorization' => [], 'Cookie' => []],
                        'extra' => ['skip_default_credentials' => true] + ($options['extra'] ?? []),
                    ] + $noAuthOptions + $options,
                );

                if ($redirectCount >= $maxRedirects) {
                    $context->passthru();
                }
            },
        );
    }

    public function getFactory(): \Closure
    {
        return $this->withOptions(...);
    }

    public function withOptions(array $options): static
    {
        $clone = clone $this;
        $clone->client = $this->client->withOptions($options);
        $clone->defaultOptions = self::mergeDefaultOptions($options, $this->defaultOptions);
        $clone->configuredOptions = $options + $this->configuredOptions;

        return $clone;
    }

    public function reset(): void
    {
        $this->websiteRootsCache = [];
        $this->dnsCache->exchangeArray([]);

        if ($this->client instanceof ResetInterface) {
            $this->client->reset();
        }
    }

    /**
     * @param \ArrayObject<string, string> $dnsCache
     */
    private static function dnsResolve(\ArrayObject $dnsCache, string $host, array &$options): string
    {
        $ipFlags = FILTER_FLAG_IPV4 | FILTER_FLAG_IPV6;

        if (!\defined('STREAM_PF_INET6')) {
            $ipFlags &= ~FILTER_FLAG_IPV6;
        }

        if ($ip = filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) ?: $options['resolve'][$host] ?? false) {
            return $ip;
        }

        if ($dnsCache->offsetExists($host)) {
            return $options['resolve'][$host] = $dnsCache[$host];
        }

        if ($ip = gethostbynamel($host)) {
            return $options['resolve'][$host] = $dnsCache[$host] = $ip[0];
        }

        if (!(FILTER_FLAG_IPV6 & $ipFlags)) {
            return $host;
        }

        if ($ip = @dns_get_record($host, DNS_AAAA)) {
            $ip = $ip[0]['ipv6'];
        } elseif (\extension_loaded('sockets')) {
            if (!$info = socket_addrinfo_lookup($host, null, ['ai_socktype' => SOCK_STREAM, 'ai_family' => AF_INET6])) {
                return $host;
            }

            $ip = socket_addrinfo_explain($info[0])['ai_addr']['sin6_addr'];
        } elseif ('localhost' === $host || 'localhost.' === $host) {
            $ip = '::1';
        } else {
            return $host;
        }

        return $options['resolve'][$host] = $dnsCache[$host] = $ip;
    }

    private function ipCheck(string $ip, string|null $host, string $url): void
    {
        $ipFlags = FILTER_FLAG_IPV4 | FILTER_FLAG_IPV6;

        if (!\defined('STREAM_PF_INET6')) {
            $ipFlags &= ~FILTER_FLAG_IPV6;
        }

        // Quick check, but not reliable enough, see
        // https://github.com/php/php-src/issues/16944
        $ipFlags |= FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;

        if (false !== filter_var($ip, FILTER_VALIDATE_IP, $ipFlags) && !IpUtils::checkIp($ip, IpUtils::PRIVATE_SUBNETS)) {
            return;
        }

        if ($this->originAllowed($url)) {
            return;
        }

        if (null !== $host) {
            $type = 'Host';
        } else {
            $host = $ip;
            $type = 'IP';
        }

        throw new TransportException($type.\sprintf(' "%s" is blocked for "%s".', $host, $url));
    }

    private function originAllowed(string $url): bool
    {
        if (!$this->websiteRootsCache) {
            foreach ($this->framework->getAdapter(PageModel::class)->findPublishedRootPages() as $rootPage) {
                try {
                    $rootUrl = new Uri($this->urlGenerator->generate($rootPage, [], UrlGeneratorInterface::ABSOLUTE_URL));
                } catch (\Throwable) {
                    continue;
                }

                $this->websiteRootsCache[] = $rootUrl->getScheme().'://'.$rootUrl->getAuthority();
            }
        }

        $parsedUrl = new Uri($url);
        $origin = $parsedUrl->getScheme().'://'.$parsedUrl->getAuthority();

        return \in_array($origin, $this->websiteRootsCache, true);
    }
}
