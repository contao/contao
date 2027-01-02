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
use Contao\CoreBundle\InsertTag\InsertTagResult;
use Contao\CoreBundle\InsertTag\OutputType;
use Contao\CoreBundle\InsertTag\ResolvedInsertTag;
use Contao\CoreBundle\Routing\ContentUrlGenerator;
use Psr\Log\LoggerInterface;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

#[AsInsertTag('link_root_base')]
#[AsInsertTag('link_root_prefix')]
class LinkRootPrefixInsertTag implements InsertTagResolverNestedResolvedInterface
{
    public function __construct(
        private readonly ContentUrlGenerator $urlGenerator,
        private readonly LoggerInterface $contaoErrorLogger,
    ) {
    }

    public function __invoke(ResolvedInsertTag $insertTag): InsertTagResult
    {
        $parameter = $insertTag->getParameters()->get(0);
        $id = null !== $parameter && ctype_digit($parameter) ? (int) $parameter : null;

        try {
            $url = null !== $id ? rtrim($this->urlGenerator->generateRootUrl($id, 'link_root_prefix' === $insertTag->getName()), '/') : null;
        } catch (RouteNotFoundException) {
            $url = null;
        }

        if (null === $url) {
            $this->contaoErrorLogger->error(\sprintf('Could not find the website root for "%s"', $insertTag->serialize()));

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
}
