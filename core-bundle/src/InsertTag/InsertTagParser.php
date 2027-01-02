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

use Contao\CoreBundle\DependencyInjection\Attribute\AsInsertTagFlag;
use Contao\CoreBundle\EventListener\SubrequestCacheSubscriber;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\InsertTag\Exception\RecursionException;
use Contao\CoreBundle\String\HtmlDecoder;
use Contao\Environment;
use Contao\InsertTags;
use Contao\StringUtil;
use Contao\System;
use FOS\HttpCache\ResponseTagger;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Fragment\FragmentHandler;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Runtime\EscaperRuntime;

/**
 * Parse and replace insert tags.
 *
 * Formal syntax (EBNF):
 *
 *        InsertTag ::= "{{" Name Parameter * Flag * "}}"
 *             Name ::= [a-z#x80-#xFF] [a-z0-9_#x80-#xFF] *
 *        Parameter ::= "::" ( KeyValuePair | Value )
 *             Flag ::= "|" [^{}|] *
 *     KeyValuePair ::= Key "=" Value
 *              Key ::= [^{}|=] *
 *            Value ::= ( [^{}|] | InsertTag ) *
 */
class InsertTagParser implements ResetInterface
{
    private const TAG_REGEX = '
        (?\'it\'               # Named capturing group "it"
            {{                 # Starts with two opening curly braces
            [a-z0-9\x80-\xFF]  # The first letter must not be a reserved character of Twig, Mustache or similar template engines (see #805)
            (?>[^{}]|(?&it))*  # Match any character not curly brace or a nested insert tag
            }}                 # Ends with two closing curly braces
        )';

    private const PARAMETER_REGEX = '
        ::                        # Starts with double colon
        (?:
            [^{}|:]               # Match any character not curly brace, pipe or colon
            |:(?!:)               # Or a single colon (not followed by another colon)
            |'.self::TAG_REGEX.'  # Or an insert tag
        )*';

    private const MAX_RECURSION = 64;

    private array $recursionTrace = [];

    /**
     * @var array<string, InsertTagSubscription>
     */
    private array $subscriptions = [];

    /**
     * @var array<string, InsertTagSubscription>
     */
    private array $blockSubscriptions = [];

    /**
     * @var array<string, int>
     */
    private array $blockSubscriptionEndTags = [];

    /**
     * @var array<string, \Closure(InsertTagFlag, InsertTagResult): InsertTagResult>
     */
    private array $flagCallbacks = [];

    private readonly string $allowedTagsRegex;

    private readonly EscaperRuntime $escaperRuntime;

    private readonly HtmlDecoder $htmlDecoder;

    private readonly string $allowedUrlProtocolsRegex;

    public function __construct(
        private readonly ContaoFramework $framework,
        private readonly LoggerInterface $logger,
        private readonly FragmentHandler $fragmentHandler,
        private InsertTags|null $insertTags = null,
        array $allowedTags = ['*'],
        private readonly ResponseTagger|null $responseTagger = null,
        private readonly SubrequestCacheSubscriber|null $subrequestCacheSubscriber = null,
        EscaperRuntime|null $escaperRuntime = null,
        array $allowedUrlProtocols = ['http', 'https', 'mailto'],
    ) {
        $this->allowedTagsRegex = '('.implode(
            '|',
            array_map(
                static fn ($allowedTag) => '^'.implode('.+', array_map(preg_quote(...), explode('*', $allowedTag))).'$',
                $allowedTags ?: [''],
            ),
        ).')';

        $this->allowedUrlProtocolsRegex = '(^(?:'.implode('|', array_map(preg_quote(...), $allowedUrlProtocols)).'):)i';
        $this->escaperRuntime = $escaperRuntime ?? new EscaperRuntime();
        $this->htmlDecoder = new HtmlDecoder($this);
    }

    public function addSubscription(InsertTagSubscription $subscription): void
    {
        if ($subscription->asFragment) {
            trigger_deprecation('contao/core-bundle', '5.3', 'Using "asFragment: true" in the #[AsInsertTag] attribute is no longer effective and will fail in Contao 7. Render the desired ESI tag directly or use the fragment insert tag instead.');
        }

        if (1 !== preg_match($this->allowedTagsRegex, $subscription->name)) {
            return;
        }

        if (isset($this->blockSubscriptions[$subscription->name])) {
            throw new \InvalidArgumentException(\sprintf('The insert tag "%s" is already registered as a block insert tag.', $subscription->name));
        }

        $this->subscriptions[$subscription->name] = $subscription;
    }

    public function addBlockSubscription(InsertTagSubscription $subscription): void
    {
        if (1 !== preg_match($this->allowedTagsRegex, $subscription->name)) {
            return;
        }

        if (isset($this->subscriptions[$subscription->name])) {
            throw new \InvalidArgumentException(\sprintf('The block insert tag "%s" is already registered as a regular insert tag.', $subscription->name));
        }

        if (null !== $subscription->endTag) {
            $this->blockSubscriptionEndTags[$subscription->endTag] ??= 0;
            ++$this->blockSubscriptionEndTags[$subscription->endTag];
        }

        if (null !== $previousEndTag = $this->blockSubscriptions[$subscription->name]->endTag ?? null) {
            --$this->blockSubscriptionEndTags[$previousEndTag];
        }

        $this->blockSubscriptions[$subscription->name] = $subscription;
    }

    public function addFlagCallback(string $name, object $service, string $method): void
    {
        $this->flagCallbacks[$name] = $service->$method(...);
    }

    /**
     * @return string may include <esi> tags
     */
    public function replace(ParsedSequence|string $input): string
    {
        return implode(
            '',
            array_map(
                fn ($result) => $this->toOutputType($result, OutputType::html),
                $this->handleCaching($this->executeReplace($input, true, OutputType::html)),
            ),
        );
    }

    /**
     * @return ChunkedText may include <esi> tags
     *
     * @deprecated Deprecated since Contao 6.0, to be removed in Contao 7.
     */
    public function replaceChunked(string $input): ChunkedText
    {
        trigger_deprecation('contao/core-bundle', '6.0', 'Using "%s" is deprecated an will no longer work in Contao 7. Use "replace()" instead.', __METHOD__);

        return $this->toChunkedText($this->handleCaching($this->executeReplace($input, true, OutputType::html)));
    }

    /**
     * @return string does not include <esi> tags
     */
    public function replaceInline(ParsedSequence|string $input, OutputType $outputType = OutputType::html): string
    {
        $parts = $this->handleCaching($this->executeReplace($input, false, $outputType));

        return implode(
            '',
            array_map(
                fn ($result, $key) => $this->toOutputType($result, $outputType, 0 === $key || ('mailto:' === $parts[0] && 1 === $key)),
                $parts,
                array_keys($parts),
            ),
        );
    }

    /**
     * @return ChunkedText does not include <esi> tags
     *
     * @deprecated Deprecated since Contao 6.0, to be removed in Contao 7.
     */
    public function replaceInlineChunked(string $input): ChunkedText
    {
        trigger_deprecation('contao/core-bundle', '6.0', 'Using "%s" is deprecated an will no longer work in Contao 7. Use "replaceInline(…, OutputType::html)" instead.', __METHOD__);

        return $this->toChunkedText($this->handleCaching($this->executeReplace($input, false, OutputType::html)));
    }

    /**
     * @deprecated Deprecated since Contao 5.1, to be removed in Contao 7;
     *             use renderTag() instead.
     */
    public function render(string $input): string
    {
        trigger_deprecation('contao/core-bundle', '5.1', 'Using "%s()" is deprecated and will no longer work in Contao 7. Use "%s::renderTag()" instead.', __METHOD__, self::class);

        return $this->renderTag($input)->getValue();
    }

    public function renderTag(InsertTag|string $input): InsertTagResult
    {
        if ($input instanceof InsertTag) {
            $tag = $input;
        } else {
            try {
                $tag = $this->parseTag($input);
            } catch (\InvalidArgumentException $exception) {
                trigger_deprecation('contao/core-bundle', '5.0', $exception->getMessage().'. This will no longer work in Contao 7.');

                $tag = null;
            }
        }

        if ($tag && ($result = $this->renderSubscription($tag, false))) {
            return $result;
        }

        // Fallback to old implementation
        if ($input instanceof InsertTag) {
            $input = substr($input->serialize(), 2, -2);
        }

        $chunked = iterator_to_array($this->replaceInlineChunked('{{'.$input.'}}'));

        if (!$chunked) {
            return new InsertTagResult('', OutputType::text);
        }

        if (1 !== \count($chunked) || !\is_string($chunked[0][1])) {
            throw new \RuntimeException('Rendering a single insert tag has to return a single chunk');
        }

        return new InsertTagResult($chunked[0][1], ChunkedText::TYPE_RAW === $chunked[0][0] ? OutputType::html : OutputType::text);
    }

    /**
     * @internal
     */
    public function renderFlagForLegacyResult(string $flag, string $result): false|string
    {
        if (!$callback = $this->flagCallbacks[strtolower($flag)] ?? null) {
            return false;
        }

        return $callback(new InsertTagFlag($flag), new InsertTagResult($result, OutputType::html))->getValue();
    }

    public function parse(string $input, OutputType $outputType = OutputType::html): ParsedSequence
    {
        if (!$this->insertTags) {
            $this->framework->initialize();
            $this->insertTags = new InsertTags();
        }

        if (OutputType::html === $outputType) {
            $input = $this->insertTags->encodeHtmlAttributes($input);
        }

        return $this->doParse($input, $outputType);
    }

    public function parseTag(string $insertTag): InsertTag
    {
        $flags = [];

        if (preg_match('/\|[^{}]*$/', $insertTag, $flags)) {
            $insertTag = substr($insertTag, 0, \strlen($insertTag) - \strlen((string) $flags[0]));
            $flags = explode('|', substr($flags[0], 1));
        }

        $parameters = explode('::', $insertTag, 2);
        $name = array_shift($parameters);

        if (!preg_match('/^[a-z\x80-\xFF][a-z0-9_\x80-\xFF]*$/i', $name)) {
            throw new \InvalidArgumentException(\sprintf('Invalid insert tag name "%s"', $name));
        }

        if ($parameters) {
            preg_match_all('('.self::PARAMETER_REGEX.'|.)xs', '::'.$parameters[0], $parameterMatches);

            foreach ($parameterMatches[0] ?? [''] as $index => $parameterMatch) {
                if (!str_starts_with($parameterMatch, '::')) {
                    throw new \InvalidArgumentException(\sprintf('Invalid insert tag parameter syntax "%s"', $parameters[0]));
                }

                $parameterMatches[0][$index] = substr($parameterMatch, 2);
            }

            $parameters = array_map($this->parse(...), $parameterMatches[0]);
        }

        if (strtolower($name) !== $name) {
            trigger_deprecation('contao/core-bundle', '5.0', 'Insert tags with uppercase letters ("%s") are deprecated and will no longer work in Contao 7.', $name);

            $name = strtolower($name);
        }

        foreach ($flags as $flag) {
            if (strtolower($flag) !== $flag) {
                trigger_deprecation('contao/core-bundle', '5.0', 'Insert tag flags with uppercase letters ("%s") are deprecated and will no longer work in Contao 7.', $flag);
            }
        }

        $tag = new ParsedInsertTag(
            $name,
            new ParsedParameters($parameters),
            array_map(static fn ($flag) => new InsertTagFlag($flag), $flags),
        );

        if ($tag->getParameters()->hasInsertTags()) {
            return $tag;
        }

        return $this->resolveNestedTags($tag);
    }

    public function reset(): void
    {
        $this->recursionTrace = [];

        InsertTags::reset();
    }

    /**
     * @internal
     */
    public function hasInsertTag(string $name): bool
    {
        return isset($this->subscriptions[$name]) || isset($this->blockSubscriptions[$name]) || ($this->blockSubscriptionEndTags[$name] ?? 0) > 0;
    }

    private function doParse(string $input, OutputType $outputType): ParsedSequence
    {
        if (!preg_match_all('('.self::TAG_REGEX.')ix', $input, $matches, PREG_OFFSET_CAPTURE)) {
            return new ParsedSequence([$input]);
        }

        $lastOffset = 0;
        $result = [];

        foreach ($matches[0] as [$insertTag, $offset]) {
            $result[] = substr($input, $lastOffset, $offset - $lastOffset);

            try {
                $tagContent = substr($insertTag, 2, -2);

                if (OutputType::html === $outputType) {
                    $tagContent = html_entity_decode($tagContent, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
                }

                $result[] = $this->parseTag($tagContent);
            } catch (\Throwable) {
                $result[] = $insertTag;
            }

            $lastOffset = $offset + \strlen((string) $insertTag);
        }

        $result[] = substr($input, $lastOffset);

        return new ParsedSequence($result);
    }

    /**
     * @param list<InsertTagResult|string> $replaced
     *
     * @return list<InsertTagResult|string>
     */
    private function handleCaching(array $replaced): array
    {
        foreach ($replaced as $result) {
            if (\is_string($result)) {
                continue;
            }

            if ($result->getExpiresAt()) {
                $this->subrequestCacheSubscriber?->addToCurrentStrategy(
                    new Response()->setSharedMaxAge($result->getExpiresAt()->getTimestamp() - new \DateTimeImmutable()->getTimestamp()),
                );
            }

            $this->responseTagger?->addTags($result->getCacheTags());
        }

        return $replaced;
    }

    /**
     * @return list<InsertTagResult|string>
     */
    private function executeReplace(ParsedSequence|string $input, bool $allowEsiTags, OutputType $sourceType): array
    {
        if (!$input instanceof ParsedSequence) {
            $input = $this->parse($input, $sourceType);
        }

        $input = $this->handleLegacyTagsHook($input, $allowEsiTags);

        $return = [];
        $wrapStart = null;
        $wrapContent = [];

        foreach ($input as $item) {
            if (
                $wrapStart
                && $item instanceof InsertTag
                && $item->getName() === $this->blockSubscriptions[$wrapStart->getName()]->endTag
            ) {
                $return = [
                    ...$return,
                    ...$this->executeReplace(
                        $this->renderBlockSubscription($wrapStart, new ParsedSequence($wrapContent)),
                        $allowEsiTags,
                        $sourceType,
                    ),
                ];

                $wrapStart = null;
                $wrapContent = [];

                // Reprocess non-empty end tags to enable chaining block insert tags, e.g.
                // `{{iflng::de}}…{{iflng::en}}…{{iflng}}`
                if (!$item->getParameters()->all()) {
                    continue;
                }
            }

            if ($wrapStart) {
                $wrapContent[] = $item;

                continue;
            }

            if ($item instanceof InsertTagResult) {
                $return[] = $item;
                continue;
            }

            if (\is_string($item)) {
                $return[] = $item;
                continue;
            }

            if ($this->blockSubscriptions[$item->getName()] ?? false) {
                $wrapStart = $item;
                continue;
            }

            $return[] = $this->renderSubscription($item, $allowEsiTags) ?? $item->serialize();
        }

        // Missing end tag
        if ($wrapStart) {
            $return[] = $wrapStart->serialize();
            $return = [...$return, ...$this->executeReplace(new ParsedSequence($wrapContent), $allowEsiTags, $sourceType)];
        }

        return $return;
    }

    private function renderSubscription(InsertTag $tag, bool $allowEsiTags): InsertTagResult|null
    {
        if (!$subscription = $this->subscriptions[$tag->getName()] ?? null) {
            return null;
        }

        if ($subscription->resolveNestedTags) {
            $tag = $this->resolveNestedTags($tag);
        } else {
            $tag = $this->unresolveTag($tag);
        }

        if (\count($this->recursionTrace) >= self::MAX_RECURSION) {
            throw new RecursionException(\sprintf('Maximum insert tag nesting level of %s reached. Trace: %s', self::MAX_RECURSION, self::formatRecursionTrace([...$this->recursionTrace, $tag->serialize()])));
        }

        $this->recursionTrace[] = $tag->serialize();

        try {
            $result = $subscription->service->{$subscription->method}($tag);

            foreach ($tag->getFlags() as $flag) {
                // Backwards compatibility
                if ('email_url' === $tag->getName() && 1 === \count($tag->getFlags()) && \in_array($tag->getFlags()[0]->getName(), ['attr', 'urlattr'], true)) {
                    break;
                }

                // ESI tags need to be replaced before flags can be applied
                $result = $this->replaceEsiTags($result, $esiTagsCount);

                if ($esiTagsCount) {
                    $this->logger->error(
                        \sprintf(
                            'Using the insert tag flag "%s" in %s on page %s disables lazy loading of the fragment',
                            $flag->getName(),
                            $tag->serialize(),
                            $this->framework->getAdapter(Environment::class)->get('uri'),
                        ),
                    );
                }

                if ($callback = $this->flagCallbacks[strtolower($flag->getName())] ?? null) {
                    $result = $callback($flag, $result);
                } else {
                    $result = $this->handleLegacyFlagsHook($result, $flag, $tag);
                }
            }

            if (!$allowEsiTags) {
                $result = $this->replaceEsiTags($result);
            }

            return $result;
        } finally {
            array_pop($this->recursionTrace);
        }
    }

    /**
     * @see \Symfony\Component\HttpKernel\HttpCache\Esi::process()
     *
     * @param-out int $esiTagsCount
     */
    private function replaceEsiTags(InsertTagResult $result, int|null &$esiTagsCount = 0): InsertTagResult
    {
        $esiTagsCount = 0;

        if (OutputType::html !== $result->getOutputType()) {
            return $result;
        }

        $chunks = preg_split('#<esi\:include\s+(.*?)\s*(?:/|</esi\:include)>#', $result->getValue(), -1, PREG_SPLIT_DELIM_CAPTURE);

        if (\count($chunks) < 2) {
            return $result;
        }

        $i = 1;

        while (isset($chunks[$i])) {
            ++$esiTagsCount;

            $options = [];

            preg_match_all('/(src|onerror|alt)="([^"]*?)"/', $chunks[$i], $matches, PREG_SET_ORDER);

            foreach ($matches as $set) {
                $options[$set[1]] = $set[2];
            }

            if (!isset($options['src'])) {
                throw new \RuntimeException('Unable to process an ESI tag without a "src" attribute.');
            }

            $chunks[$i] = $this->fragmentHandler->render(
                $options['src'],
                'inline',
                [
                    'alt' => $options['alt'] ?? '',
                    'ignore_errors' => 'continue' === ($options['onerror'] ?? ''),
                ],
            );

            $i += 2;
        }

        return $result->withValue(implode('', $chunks));
    }

    private function renderBlockSubscription(InsertTag $tag, ParsedSequence|null $content = null): ParsedSequence|null
    {
        if (!$subscription = $this->blockSubscriptions[$tag->getName()] ?? null) {
            return null;
        }

        if ($subscription->resolveNestedTags) {
            $tag = $this->resolveNestedTags($tag);
        } else {
            $tag = $this->unresolveTag($tag);
        }

        if (\count($this->recursionTrace) > self::MAX_RECURSION) {
            throw new \RuntimeException(\sprintf('Maximum insert tag recursion level of %s reached. Trace: %s', self::MAX_RECURSION, self::formatRecursionTrace([...$this->recursionTrace, $tag->serialize()])));
        }

        $this->recursionTrace[] = $tag->serialize();

        try {
            return $subscription->service->{$subscription->method}($tag, $content);
        } finally {
            array_pop($this->recursionTrace);
        }
    }

    private function toOutputType(InsertTagResult|string $result, OutputType $outputType, bool $allowFullUrl = false): string
    {
        if (\is_string($result)) {
            return $result;
        }

        if ($result->getOutputType() === $outputType) {
            return $result->getValue();
        }

        $value = $result->getValue();

        if (OutputType::text === $outputType && OutputType::html === $result->getOutputType()) {
            $value = $this->htmlDecoder->htmlToPlainText($result->getValue(), null, false);
        }

        if (OutputType::url === $outputType && OutputType::html === $result->getOutputType()) {
            $value = StringUtil::revertInputEncoding($result->getValue());
        }

        if (
            $allowFullUrl
            && OutputType::url === $outputType
            && OutputType::html === $result->getOutputType()
            && (preg_match($this->allowedUrlProtocolsRegex, $value) || !preg_match('/^[\x00-\x20]*[a-z][a-z0-9+.-]*:/i', $value))
        ) {
            return preg_replace_callback('/[^A-Za-z0-9\-_.~;\/?:@&=+$,#%\[\]]+/', static fn ($matches) => rawurlencode($matches[0]), $value);
        }

        return match ($outputType) {
            OutputType::text => $value,
            OutputType::html => StringUtil::specialchars($value),
            OutputType::js => (string) $this->escaperRuntime->escape($value, 'js', 'UTF-8'),
            OutputType::css => (string) $this->escaperRuntime->escape($value, 'css', 'UTF-8'),
            OutputType::url => (string) $this->escaperRuntime->escape($value, 'url', 'UTF-8'),
        };
    }

    private static function formatRecursionTrace(array $trace): string
    {
        if (!$trace) {
            return '';
        }

        $seen = [];

        foreach ($trace as $index => $entry) {
            if (isset($seen[$entry])) {
                $trace = [...\array_slice($trace, 0, $index + 1), '... (repeats)'];

                break;
            }

            $seen[$entry] = $index;
        }

        return implode(' -> ', $trace);
    }

    private function resolveNestedTags(InsertTag $tag): ResolvedInsertTag
    {
        if ($tag instanceof ResolvedInsertTag) {
            return $tag;
        }

        if ($tag instanceof ParsedInsertTag) {
            return new ResolvedInsertTag(
                $tag->getName(),
                $this->resolveParameters($tag->getParameters()),
                $tag->getFlags(),
            );
        }

        throw new \InvalidArgumentException(\sprintf('Unsupported insert tag class "%s"', $tag::class));
    }

    private function unresolveTag(InsertTag $tag): ParsedInsertTag
    {
        if ($tag instanceof ParsedInsertTag) {
            return $tag;
        }

        if ($tag instanceof ResolvedInsertTag) {
            return new ParsedInsertTag(
                $tag->getName(),
                new ParsedParameters(array_map(static fn ($param) => new ParsedSequence([(string) $param]), $tag->getParameters()->all())),
                $tag->getFlags(),
            );
        }

        throw new \InvalidArgumentException(\sprintf('Unsupported insert tag class "%s"', $tag::class));
    }

    private function resolveParameters(ParsedParameters $parameters): ResolvedParameters
    {
        $resolvedParameters = [];

        foreach ($parameters->all() as $parameter) {
            $value = '';

            foreach ($parameter as $item) {
                if (\is_string($item)) {
                    $value .= $item;

                    continue;
                }

                $value .= $this->renderTag($item)->getValue();
            }

            $resolvedParameters[] = $value;
        }

        return new ResolvedParameters($resolvedParameters);
    }

    /**
     * @param list<InsertTagResult|string> $results
     */
    private function toChunkedText(array $results): ChunkedText
    {
        $chunked = [];

        foreach ($results as $result) {
            if (\is_string($result)) {
                $chunked[] = $result;
                $chunked[] = '';
            } elseif (OutputType::html === $result->getOutputType()) {
                $chunked[] = '';
                $chunked[] = $result->getValue();
            } else {
                $chunked[] = '';
                $chunked[] = StringUtil::specialchars($result->getValue());
            }
        }

        return new ChunkedText($chunked);
    }

    private function callLegacyClass(string $input, bool $allowEsiTags): ChunkedText
    {
        if (!$this->insertTags) {
            $this->framework->initialize();
            $this->insertTags = new InsertTags();
        }

        return $this->insertTags->replaceInternal($input, $allowEsiTags, $this);
    }

    private function handleLegacyTagsHook(ParsedSequence $input, bool $allowEsiTags): ParsedSequence
    {
        if (empty($GLOBALS['TL_HOOKS']['replaceInsertTags'])) {
            return $input;
        }

        $hasLegacyTags = false;

        foreach ($input as $item) {
            if (
                (\is_string($item) && str_contains($item, '{{'))
                || ($item instanceof InsertTag && !$this->hasInsertTag($item->getName()))
            ) {
                $hasLegacyTags = true;
                break;
            }
        }

        if (!$hasLegacyTags) {
            return $input;
        }

        $outputs = [];

        foreach ($this->callLegacyClass($input->serialize(), $allowEsiTags) as [$type, $chunk]) {
            $outputs[] = match ($type) {
                ChunkedText::TYPE_TEXT => iterator_to_array($this->doParse($chunk, OutputType::html)),
                ChunkedText::TYPE_RAW => [new InsertTagResult($chunk, OutputType::html)],
            };
        }

        return new ParsedSequence(array_merge(...$outputs));
    }

    private function handleLegacyFlagsHook(InsertTagResult $result, InsertTagFlag $flag, InsertTag $tag): InsertTagResult
    {
        if (!isset($GLOBALS['TL_HOOKS']['insertTagFlags']) || !\is_array($GLOBALS['TL_HOOKS']['insertTagFlags'])) {
            return $result;
        }

        trigger_deprecation('contao/core-bundle', '5.2', 'Using the "insertTagFlags" hook is deprecated and will no longer work in Contao 7. Use the "%s" attribute instead.', AsInsertTagFlag::class);

        // Set up as variables as they may be used by reference in the hooks
        $flagName = $flag->getName();
        $tagNameAndParameters = $tag->getName().$tag->getParameters()->serialize();
        $currentResult = $result->getValue();
        $flags = array_map(static fn ($flag) => $flag->getName(), $tag->getFlags());
        $allowEsiTags = false;
        $tags = ['', substr($tag->serialize(), 2, -2), ''];
        $rit = 0;
        $cnt = 3;

        foreach ($GLOBALS['TL_HOOKS']['insertTagFlags'] as $callback) {
            $hookResult = System::importStatic($callback[0])->{$callback[1]}(
                $flagName,
                $tagNameAndParameters,
                $currentResult,
                $flags,
                $allowEsiTags,
                $tags,
                [],
                $rit,
                $cnt,
            );

            // Replace the tag and stop the loop
            if (false !== $hookResult) {
                return $result
                    ->withValue((string) $hookResult)
                    ->withOutputType(OutputType::html === $result->getOutputType() ? OutputType::html : OutputType::text)
                ;
            }
        }

        $this->logger->error('Unknown insert tag flag "'.$flag->getName().'" in '.$tag->serialize().' on page '.$this->framework->getAdapter(Environment::class)->get('uri'));

        return $result;
    }
}
