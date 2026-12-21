<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\InsertTag;

use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Routing\ContentUrlGenerator;
use Contao\CoreBundle\Util\UrlUtil;
use Contao\FilesModel;
use Contao\PageModel;
use Contao\StringUtil;
use Contao\Validator;
use Dom\Element;
use Dom\HTMLDocument;
use Nyholm\Psr7\Uri;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Contracts\Service\ResetInterface;

class RichTextUrlConverter implements ResetInterface
{
    /**
     * @var array<string, string|null>|null
     */
    private array|null $rootPrefixes = null;

    public function __construct(
        private readonly ContentUrlGenerator $urlGenerator,
        private readonly ContaoFramework $framework,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function toEditor(string $html): string
    {
        return $this->replaceUrls($html, $this->getEditorUrl(...));
    }

    public function toStorage(string $html, string $original = ''): string
    {
        $sources = $this->getOriginalUrls($original);

        return $this->replaceUrls(
            $html,
            function (string $url, string $attribute) use (&$sources): string {
                $key = $this->getComparisonKey($url);

                // Consume each original reference only once so new copies use normal URL conversion
                if (!empty($sources[$attribute][$key])) {
                    $source = array_shift($sources[$attribute][$key]);

                    if (null !== $source) {
                        return $source;
                    }
                }

                $url = $this->makeAbsolute($url);

                if (!str_starts_with($url, 'https://') && !str_starts_with($url, 'http://')) {
                    return $url;
                }

                $base = $this->getBaseUrl();

                // Managed files must keep their UUID even when the editor submits an absolute URL
                if (str_starts_with($url, $base)) {
                    $path = substr($url, \strlen($base));

                    if ('' !== $path && !strpbrk($path, '?#')) {
                        $file = $this->framework->getAdapter(FilesModel::class)->findByPath(rawurldecode($path));

                        if (null !== $file) {
                            return '{{file::'.StringUtil::binToUuid($file->uuid).'|urlattr}}';
                        }
                    }
                }

                return $this->replaceRoot($url);
            },
        );
    }

    public function reset(): void
    {
        $this->rootPrefixes = null;
    }

    private function getEditorUrl(string $url, string $attribute): string
    {
        if (preg_match('/^\{\{env::base_path(?:\|urlattr)?}}\//', $url, $matches)) {
            if ('img.src' !== $attribute) {
                return $url;
            }

            return $this->resolveFile(substr($url, \strlen($matches[0])));
        }

        if (preg_match('/^\{\{link_root_(base|prefix)::(\d+)(?:\|urlattr)?}}/', $url, $matches)) {
            try {
                $base = rtrim($this->urlGenerator->generateRootUrl((int) $matches[2], 'prefix' === $matches[1]), '/');
            } catch (RouteNotFoundException) {
                return $url;
            }

            return $base.$this->resolveFile(substr($url, \strlen($matches[0])));
        }

        // Resolve files last so the picker receives installation-relative paths
        return $this->resolveFile($this->makeAbsolute($url));
    }

    private function resolveFile(string $url): string
    {
        if (!preg_match('/\{\{file::([^}|]+)(?:\|[^}]*)?}}$/i', $url, $matches) || !Validator::isStringUuid($matches[1])) {
            return $url;
        }

        $file = $this->framework->getAdapter(FilesModel::class)->findByUuid($matches[1]);

        if (null === $file) {
            return $url;
        }

        $path = implode('/', array_map(rawurlencode(...), explode('/', $file->path)));

        return substr($url, 0, -\strlen($matches[0])).$path;
    }

    /**
     * @return array<string, array<string, list<string|null>>>
     */
    private function getOriginalUrls(string $html): array
    {
        if (!str_contains($html, '{{link_root_') && !str_contains($html, '{{env::base_path')) {
            return [];
        }

        $sources = [];

        foreach ($this->getUrlAttributes($this->createFragment($html)) as [$element, $name, $url]) {
            $attribute = $element->localName.'.'.$name;
            $preview = $this->getEditorUrl($url, $attribute);
            $legacy = str_starts_with($url, '{{env::base_path');

            // Validation adds the urlattr flag to each insert tag left in the editor URL
            if (str_contains($preview, '{{')) {
                $preview = preg_replace('/(?:\|(?:url)?attr)?}}/', '|urlattr}}', $preview);
            }

            // Other URLs can have the same preview and must keep their place
            $sources[$attribute][$this->getComparisonKey($preview)][] = $legacy || str_starts_with($url, '{{link_root_') ? $url : null;
        }

        return $sources;
    }

    private function getComparisonKey(string $url): string
    {
        // Compare escaped query separators equally without decoding insert tag braces
        return htmlspecialchars_decode($url, ENT_QUOTES | ENT_HTML5);
    }

    /**
     * @return array<string, string|null>
     */
    private function getRootPrefixes(): array
    {
        if (null !== $this->rootPrefixes) {
            return $this->rootPrefixes;
        }

        $this->framework->initialize();
        $roots = $this->framework->getAdapter(PageModel::class)->findPublishedRootPages();
        $configured = [];
        $domainless = [];

        foreach ($roots ?? [] as $root) {
            if ($root->dns) {
                $this->addRootPrefixes($root, $configured);
            } else {
                $this->addRootPrefixes($root, $domainless);
            }
        }

        // Prefer an explicit domain when both roots generate the same URL
        return $this->rootPrefixes = $configured + $domainless;
    }

    /**
     * @param array<string, string|null> $prefixes
     */
    private function addRootPrefixes(PageModel $root, array &$prefixes): void
    {
        if ('' !== $root->urlPrefix) {
            $prefix = rtrim($this->urlGenerator->generateRootUrl($root), '/');
            $prefixes[$prefix] = \array_key_exists($prefix, $prefixes) ? null : '{{link_root_prefix::'.$root->id.'}}';
        }

        if ($root->fallback) {
            $base = rtrim($this->urlGenerator->generateRootUrl($root, includePrefix: false), '/');
            $prefixes[$base] = \array_key_exists($base, $prefixes) ? null : '{{link_root_base::'.$root->id.'}}';
        }
    }

    private function replaceRoot(string $url): string
    {
        $match = null;
        $length = 0;

        foreach ($this->getRootPrefixes() as $prefix => $tag) {
            $size = \strlen($prefix);

            if ($size <= $length || !str_starts_with($url, $prefix)) {
                continue;
            }

            // An ambiguous language prefix must also prevent a shorter fallback match
            if (!isset($url[$size]) || str_contains('/?#', $url[$size])) {
                $match = $tag;
                $length = $size;
            }
        }

        return null === $match ? $url : $match.substr($url, $length);
    }

    private function makeAbsolute(string $url): string
    {
        if ('' === $url || '#' === $url[0] || str_starts_with($url, '{{') || preg_match('/^[a-z][a-z0-9+.-]*:/i', $url)) {
            return $url;
        }

        if (str_starts_with($url, '//')) {
            return $this->requestStack->getCurrentRequest()->getScheme().':'.$url;
        }

        // Keep insert tags and numeric HTML references out of the URI parser. The
        // placeholder preserves a preceding slash, query delimiter or fragment delimiter
        [$relative, $suffix] = preg_split('/(?=\{\{|&#)/', $url, 2) + [1 => ''];

        if ('' !== $suffix) {
            $relative .= '_';
        }

        try {
            $absolute = UrlUtil::makeAbsolute($relative, $this->getBaseUrl());

            // Path normalization removes the trailing slash from relative directory links
            if (str_ends_with(parse_url($relative, PHP_URL_PATH) ?: '', '/')) {
                $uri = new Uri($absolute);

                if (!str_ends_with($uri->getPath(), '/')) {
                    $absolute = (string) $uri->withPath($uri->getPath().'/');
                }
            }

            return '' === $suffix ? $absolute : substr($absolute, 0, -1).$suffix;
        } catch (\InvalidArgumentException) {
            return $url;
        }
    }

    private function getBaseUrl(): string
    {
        $request = $this->requestStack->getCurrentRequest();

        return $request->getSchemeAndHttpHost().$request->getBasePath().'/';
    }

    private function createFragment(string $html): Element
    {
        $fragment = HTMLDocument::createEmpty()->createElement('div');

        // Keep character references intact so encoded braces cannot become active insert tags
        $fragment->innerHTML = str_replace('&', '&amp;', $html);

        return $fragment;
    }

    /**
     * @return iterable<array{Element, string, string}>
     */
    private function getUrlAttributes(Element $fragment): iterable
    {
        foreach ($fragment->querySelectorAll('[href], [src]') as $element) {
            foreach (['href', 'src'] as $name) {
                $url = $element->getAttribute($name);

                if (null !== $url) {
                    yield [$element, $name, $url];
                }
            }
        }
    }

    /**
     * @param callable(string, string): string $convert
     */
    private function replaceUrls(string $html, callable $convert): string
    {
        $fragment = $this->createFragment($html);
        $changed = false;

        foreach ($this->getUrlAttributes($fragment) as [$element, $name, $url]) {
            $converted = $convert($url, $element->localName.'.'.$name);

            if ($converted !== $url) {
                $element->setAttribute($name, $converted);
                $changed = true;
            }
        }

        return $changed ? str_replace('&amp;', '&', $fragment->innerHTML) : $html;
    }
}
