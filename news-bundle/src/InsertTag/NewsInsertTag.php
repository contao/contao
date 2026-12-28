<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\NewsBundle\InsertTag;

use Contao\CoreBundle\DependencyInjection\Attribute\AsInsertTag;
use Contao\CoreBundle\Exception\ForwardPageNotFoundException;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\InsertTag\InsertTagResult;
use Contao\CoreBundle\InsertTag\OutputType;
use Contao\CoreBundle\InsertTag\ResolvedInsertTag;
use Contao\CoreBundle\InsertTag\Resolver\InsertTagResolverNestedResolvedInterface;
use Contao\CoreBundle\Routing\ContentUrlGenerator;
use Contao\CoreBundle\String\HtmlAttributes;
use Contao\NewsModel;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

#[AsInsertTag('news', suggestions: ['{{news::*}}'], group: 'news')]
#[AsInsertTag('news_open', suggestions: ['{{news_open::*}}{{link_close}}'], group: 'news')]
#[AsInsertTag('news_url', suggestions: ['{{news_url::*}}'], group: 'news')]
#[AsInsertTag('news_title', suggestions: ['{{news_title::*}}'], group: 'news')]
#[AsInsertTag('news_teaser')]
class NewsInsertTag implements InsertTagResolverNestedResolvedInterface
{
    public function __construct(
        private readonly ContaoFramework $framework,
        private readonly ContentUrlGenerator $urlGenerator,
        private readonly Environment $twig,
        private readonly HtmlSanitizerInterface $htmlSanitizer,
    ) {
    }

    public function __invoke(ResolvedInsertTag $insertTag): InsertTagResult
    {
        $this->framework->initialize();

        $arguments = \array_slice($insertTag->getParameters()->all(), 1);
        $adapter = $this->framework->getAdapter(NewsModel::class);

        if (!$model = $adapter->findByIdOrAlias($insertTag->getParameters()->get(0))) {
            return new InsertTagResult('');
        }

        return match ($insertTag->getName()) {
            'news' => new InsertTagResult(
                $this->twig->createTemplate('<a href="{{ url }}"{{ attributes }}>{{ label|insert_tag_html }}</a>')->render([
                    'url' => $this->generateNewsUrl($model, $arguments),
                    'attributes' => new HtmlAttributes(\in_array('blank', $arguments, true) ? 'target="_blank" rel="noreferrer noopener"' : ''),
                    'label' => $model->headline,
                ]),
                OutputType::html,
            ),
            'news_open' => new InsertTagResult(
                $this->twig->createTemplate('<a href="{{ url }}"{{ attributes }}>')->render([
                    'url' => $this->generateNewsUrl($model, $arguments),
                    'attributes' => new HtmlAttributes(\in_array('blank', $arguments, true) ? 'target="_blank" rel="noreferrer noopener"' : ''),
                ]),
                OutputType::html,
            ),
            'news_url' => new InsertTagResult($this->generateNewsUrl($model, $arguments), OutputType::url),
            'news_title' => new InsertTagResult($model->headline),
            'news_teaser' => new InsertTagResult($this->htmlSanitizer->sanitize($model->teaser ?? ''), OutputType::html),
            default => new InsertTagResult(''),
        };
    }

    private function generateNewsUrl(NewsModel $model, array $arguments): string
    {
        try {
            return $this->urlGenerator->generate($model, [], \in_array('absolute', $arguments, true) ? UrlGeneratorInterface::ABSOLUTE_URL : UrlGeneratorInterface::ABSOLUTE_PATH);
        } catch (ForwardPageNotFoundException) {
            return '';
        }
    }
}
