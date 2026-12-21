<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\InsertTag\Resolver;

use Contao\CoreBundle\DependencyInjection\Attribute\AsInsertTag;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\InsertTag\InsertTagResult;
use Contao\CoreBundle\InsertTag\OutputType;
use Contao\CoreBundle\InsertTag\ResolvedInsertTag;
use Contao\CoreBundle\Routing\ContentUrlGenerator;
use Contao\PageModel;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;

#[AsInsertTag('link_root_prefix')]
class LinkRootPrefixInsertTag implements InsertTagResolverNestedResolvedInterface, ResetInterface
{
    /**
     * @var array<int, string>
     */
    private array $prefixes = [];

    /**
     * @var array<int, string>|null
     */
    private array|null $prefixesWithDomain = null;

    public function __construct(
        private readonly ContaoFramework $framework,
        private readonly ContentUrlGenerator $urlGenerator,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(ResolvedInsertTag $insertTag): InsertTagResult
    {
        $parameter = $insertTag->getParameters()->get(0);
        $id = null !== $parameter && ctype_digit($parameter) ? (int) $parameter : null;

        $url = null !== $id ? $this->getPrefix($id) : null;

        if (null === $url) {
            $this->logger->warning(\sprintf('Could not find the website root for "%s".', $insertTag->serialize()));

            // Falling back to the current host could send visitors to a different website
            // when shared content outlives its target root
            $url = 'https://missing-root.invalid';
        }

        return new InsertTagResult(
            $url,
            OutputType::url,
            cacheTags: null !== $id ? ['contao.db.tl_page.'.$id] : [],
        );
    }

    public function getPrefix(int $id): string|null
    {
        if (isset($this->prefixes[$id])) {
            return $this->prefixes[$id];
        }

        // Existing links must keep their domain even when the root is unpublished
        $this->framework->initialize();
        $root = $this->framework->getAdapter(PageModel::class)->findById($id);

        if (null === $root || 'root' !== $root->type) {
            return null;
        }

        // A domainless root depends on the current request context
        if (!$root->dns) {
            return $this->generatePrefix($root);
        }

        return $this->prefixes[$id] = $this->generatePrefix($root);
    }

    /**
     * @return array<int, string>
     */
    public function getPrefixesWithDomain(): array
    {
        if (null !== $this->prefixesWithDomain) {
            return $this->prefixesWithDomain;
        }

        $this->framework->initialize();
        $roots = $this->framework->getAdapter(PageModel::class)->findPublishedRootPages();
        $prefixes = [];

        foreach ($roots ?? [] as $root) {
            // A domainless root would change the target when content is reused on another host
            if ($root->dns) {
                $id = (int) $root->id;
                $prefixes[$id] = $this->prefixes[$id] ??= $this->generatePrefix($root);
            }
        }

        return $this->prefixesWithDomain = $prefixes;
    }

    public function reset(): void
    {
        $this->prefixes = [];
        $this->prefixesWithDomain = null;
    }

    private function generatePrefix(PageModel $root): string
    {
        return rtrim($this->urlGenerator->generateRootUrl($root), '/');
    }
}
