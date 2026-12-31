<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Routing\ResponseContext\HtmlHeadBag;

use Contao\CoreBundle\String\HtmlAttributes;
use Symfony\Component\HttpFoundation\Request;

final class HtmlHeadBag
{
    private string $name = '';

    private string $title = '';

    private string $metaDescription = '';

    private string $metaRobots = 'index,follow';

    private string $canonicalUri = '';

    private array $keepParamsForCanonical = [];

    /**
     * @var list<HtmlAttributes>
     */
    private array $metaTags = [];

    /**
     * @var list<HtmlAttributes>
     */
    private array $linkTags = [];

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function getMetaDescription(): string
    {
        return $this->metaDescription;
    }

    public function setMetaDescription(string $metaDescription): self
    {
        $this->metaDescription = $metaDescription;

        return $this;
    }

    public function getMetaRobots(): string
    {
        return $this->metaRobots;
    }

    public function setMetaRobots(string $metaRobots): self
    {
        $this->metaRobots = $metaRobots;

        return $this;
    }

    public function setKeepParamsForCanonical(array $keepParamsForCanonical): self
    {
        $this->keepParamsForCanonical = $keepParamsForCanonical;

        return $this;
    }

    public function getKeepParamsForCanonical(): array
    {
        return $this->keepParamsForCanonical;
    }

    public function addKeepParamsForCanonical(string $param): self
    {
        $this->keepParamsForCanonical[] = $param;

        return $this;
    }

    public function setCanonicalUri(string $canonicalUri): self
    {
        $this->canonicalUri = $canonicalUri;

        return $this;
    }

    public function getCanonicalUri(): string
    {
        return $this->canonicalUri;
    }

    public function getCanonicalUriForRequest(Request $request): string
    {
        if ($this->canonicalUri) {
            // Make sure the custom URI is normalized as well
            return Request::create($this->canonicalUri)->getUri();
        }

        $params = [];

        foreach ($request->query->all() as $originalParam => $value) {
            foreach ($this->getKeepParamsForCanonical() as $param) {
                $regex = \sprintf('/^%s$/', str_replace('\*', '.*', preg_quote($param, '/')));

                if (preg_match($regex, (string) $originalParam)) {
                    $params[$originalParam] = $value;
                }
            }
        }

        $request = Request::create(
            $request->getSchemeAndHttpHost().$request->getBaseUrl().$request->getPathInfo(),
            $request->getMethod(),
            $params,
        );

        return $request->getUri();
    }

    /**
     * @return list<HtmlAttributes>
     */
    public function getMetaTags(): array
    {
        return $this->metaTags;
    }

    public function setMetaTags(array $metaTags): self
    {
        $this->metaTags = $metaTags;

        return $this;
    }

    public function addMetaTag(HtmlAttributes $metaTag): self
    {
        $this->metaTags[] = $metaTag;

        return $this;
    }

    public function removeMetaTag(string $key, string $value): self
    {
        $this->metaTags = array_filter($this->metaTags, static fn (HtmlAttributes $metaTag): bool => ($metaTag[$key] ?? null) !== $value);

        return $this;
    }

    /**
     * @return list<HtmlAttributes>
     */
    public function getLinkTags(): array
    {
        return $this->linkTags;
    }

    public function setLinkTags(array $linkTags): self
    {
        $this->linkTags = $linkTags;

        return $this;
    }

    public function addLinkTag(HtmlAttributes $linkTag): self
    {
        $this->linkTags[] = $linkTag;

        return $this;
    }

    public function removeLinkTag(string $key, string $value): self
    {
        $this->linkTags = array_filter($this->linkTags, static fn (HtmlAttributes $linkTag): bool => ($linkTag[$key] ?? null) !== $value);

        return $this;
    }
}
