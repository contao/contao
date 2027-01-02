<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CalendarBundle\InsertTag;

use Contao\CalendarEventsModel;
use Contao\CoreBundle\DependencyInjection\Attribute\AsInsertTag;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\InsertTag\Exception\InvalidInsertTagException;
use Contao\CoreBundle\InsertTag\InsertTagResult;
use Contao\CoreBundle\InsertTag\OutputType;
use Contao\CoreBundle\InsertTag\ResolvedInsertTag;
use Contao\CoreBundle\InsertTag\Resolver\InsertTagResolverNestedResolvedInterface;
use Contao\CoreBundle\Routing\ContentUrlGenerator;
use Contao\CoreBundle\String\HtmlAttributes;
use Contao\StringUtil;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * @internal
 */
#[AsInsertTag('event', suggestions: ['{{event::*}}'], group: 'event')]
#[AsInsertTag('event_open', suggestions: ['{{event_open::*}}{{link_close}}'], group: 'event')]
#[AsInsertTag('event_url', suggestions: ['{{event_url::*}}'], group: 'event')]
#[AsInsertTag('event_title', suggestions: ['{{event_title::*}}'], group: 'event')]
#[AsInsertTag('event_teaser')]
class EventInsertTag implements InsertTagResolverNestedResolvedInterface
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
        return $this->replaceEventInsertTag(
            $insertTag->getName(),
            $insertTag->getParameters()->get(0),
            \array_slice($insertTag->getParameters()->all(), 1),
        );
    }

    private function replaceEventInsertTag(string $insertTag, string $idOrAlias, array $arguments): InsertTagResult
    {
        $this->framework->initialize();

        $adapter = $this->framework->getAdapter(CalendarEventsModel::class);

        if (!$model = $adapter->findByIdOrAlias($idOrAlias)) {
            return new InsertTagResult('');
        }

        $generateUrl = fn () => $this->urlGenerator->generate(
            $model,
            [],
            \in_array('absolute', $arguments, true) ? UrlGeneratorInterface::ABSOLUTE_URL : UrlGeneratorInterface::ABSOLUTE_PATH,
        );

        return match ($insertTag) {
            'event' => new InsertTagResult(
                $this->twig->createTemplate('<a href="{{ url }}"{{ attributes }}>{{ label|insert_tag_html }}</a>')->render([
                    'url' => $generateUrl(),
                    'attributes' => new HtmlAttributes(\in_array('blank', $arguments, true) ? 'target="_blank" rel="noreferrer noopener"' : ''),
                    'label' => $model->title,
                ]),
                OutputType::html,
            ),
            'event_open' => new InsertTagResult(
                $this->twig->createTemplate('<a href="{{ url }}"{{ attributes }}>')->render([
                    'url' => $generateUrl(),
                    'attributes' => new HtmlAttributes(\in_array('blank', $arguments, true) ? 'target="_blank" rel="noreferrer noopener"' : ''),
                ]),
                OutputType::html,
            ),
            'event_url' => new InsertTagResult(
                StringUtil::specialcharsAttribute($generateUrl()),
                OutputType::url,
            ),
            'event_title' => new InsertTagResult($model->title),
            'event_teaser' => new InsertTagResult($this->htmlSanitizer->sanitize($model->teaser ?? ''), OutputType::html),
            default => throw new InvalidInsertTagException(),
        };
    }
}
