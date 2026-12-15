<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\String;

use Contao\StringUtil;

/**
 * @implements \IteratorAggregate<string, string|false>
 * @implements \ArrayAccess<string, \Stringable|bool|float|int|string|null>
 */
class HtmlAttributes implements \Stringable, \JsonSerializable, \IteratorAggregate, \ArrayAccess
{
    private const ATTRIBUTE_SEPARATORS = [
        'accept' => ', ',
        'exportparts' => ', ',
        'imagesizes' => ', ',
        'imagesrcset' => ', ',
        'media' => ', ',
        'sizes' => ', ',
        'srcset' => ', ',
        'allow' => '; ',
        'csp' => '; ',
        'coords' => ',',
    ];

    private const ESCAPED_VALUE_CACHE_LIMIT = 4096;

    private const VALIDATED_NAME_CACHE_LIMIT = 256;

    /**
     * @var array<array-key, string>
     */
    private array $attributes = [];

    /**
     * @param iterable<string, \Stringable|bool|float|int|string|null>|string|self|null $attributes
     */
    public function __construct(iterable|self|string|null $attributes = null)
    {
        $this->mergeWith($attributes);
    }

    /**
     * Outputs the attributes as a string that is safe to be placed inside HTML tags.
     * The output will contain a leading space if there is at least one property set,
     * e.g. ' foo="bar" bar="42"'.
     */
    public function __toString(): string
    {
        return $this->toString();
    }

    /**
     * Merges these instance's attributes with those of another instance/string/array
     * of attributes.
     *
     * If a falsy $condition is specified, the method is a no-op.
     *
     * @param iterable<string, \Stringable|bool|float|int|string|null>|string|self|null $attributes
     */
    public function mergeWith(iterable|self|string|null $attributes = null, mixed $condition = true): self
    {
        if (empty($attributes) || !$this->test($condition)) {
            return $this;
        }

        if ($attributes instanceof RecordingHtmlAttributes) {
            $attributes->replay($this);

            return $this;
        }

        if ($attributes instanceof self) {
            foreach ($attributes->attributes as $name => $value) {
                $this->mergeAttribute((string) $name, $value, true);
            }

            return $this;
        }

        if (\is_string($attributes)) {
            foreach ($this->parseString($attributes) as $name => $value) {
                try {
                    $this->mergeAttribute($name, $value);
                } catch (\InvalidArgumentException) {
                    // Skip invalid attributes
                }
            }

            return $this;
        }

        foreach ($attributes as $name => $value) {
            $this->mergeAttribute((string) $name, $value);
        }

        return $this;
    }

    /**
     * Sets a property and validates the name. If the given $value is false the
     * property will be unset instead. All values will be coerced to strings, whereby
     * null and true will result in an empty string.
     *
     * If a falsy $condition is specified, the method is a no-op.
     */
    public function set(string $name, \Stringable|bool|float|int|string|null $value = true, mixed $condition = true): self
    {
        if (!$this->test($condition)) {
            return $this;
        }

        if (\is_float($value)) {
            try {
                $value = StringUtil::numberToString($value);
            } catch (\InvalidArgumentException) {
                $value = false;
            }
        }

        $name = strtolower($name);

        $this->validateAttributeName($name);

        // Unset if value is set to false
        if (false === $value) {
            unset($this->attributes[$name]);

            return $this;
        }

        $normalizedValue = true === $value ? '' : (string) $value;

        if (($this->attributes[$name] ?? null) === $normalizedValue) {
            return $this;
        }

        $this->attributes[$name] = $normalizedValue;

        // Normalize class names and style attributes
        if ('class' === $name) {
            $this->addClass('');
        } elseif ('style' === $name) {
            $this->addStyle([]);
        }

        return $this;
    }

    /**
     * Set the property $name to $value if the value is truthy.
     */
    public function setIfExists(string $name, \Stringable|bool|float|int|string|null $value): self
    {
        if ($this->test($value)) {
            $this->set($name, $value);
        }

        return $this;
    }

    /**
     * Unset the property $name.
     *
     * If a falsy $condition is specified, the method is a no-op.
     */
    public function unset(string $name, mixed $condition = true): self
    {
        if (!$this->test($condition)) {
            return $this;
        }

        unset($this->attributes[strtolower($name)]);

        return $this;
    }

    /**
     * Adds $values to a list in the property $name. The used separator depends on the
     * attribute name and defaults to a single space character. Class and style use
     * their respective syntax.
     *
     * If a falsy $condition is specified, the method is a no-op.
     *
     * @param \Stringable|array<string>|float|int|string|null $values
     */
    public function add(string $name, \Stringable|array|float|int|string|null $values = null, mixed $condition = true, string|null $separator = null): self
    {
        if (!$this->test($condition)) {
            return $this;
        }

        if (\is_float($values)) {
            try {
                $values = StringUtil::numberToString($values);
            } catch (\InvalidArgumentException) {
                return $this;
            }
        }

        $name = strtolower($name);

        $this->validateAttributeName($name);

        $values = \is_array($values) ? $values : (string) $values;

        if ('' === $values || [] === $values) {
            return $this;
        }

        if ('class' === $name) {
            return $this->addClass($values);
        }

        if ('style' === $name) {
            return $this->addStyle($values);
        }

        $separator ??= self::ATTRIBUTE_SEPARATORS[$name] ?? ' ';

        if ('' !== ($previousValue = $this->attributes[$name] ?? '')) {
            $previousValue .= $separator;
        }

        if (\is_array($values)) {
            $values = implode($separator, $values);
        }

        return $this->set($name, "$previousValue$values");
    }

    /**
     * Removes $values from a list in the property $name. The used separator depends
     * on the attribute name and defaults to a single space character. Class and style
     * use their respective syntax. Empty attributes get unset.
     *
     * If a falsy $condition is specified, the method is a no-op.
     *
     * @param \Stringable|array<string>|float|int|string|null $values
     */
    public function remove(string $name, \Stringable|array|float|int|string|null $values = null, mixed $condition = true, string|null $separator = null): self
    {
        if (!$this->test($condition)) {
            return $this;
        }

        if (\is_float($values)) {
            try {
                $values = StringUtil::numberToString($values);
            } catch (\InvalidArgumentException) {
                return $this;
            }
        }

        $name = strtolower($name);

        $this->validateAttributeName($name);

        $values = \is_array($values) ? $values : (string) $values;

        if ('' === $values || [] === $values) {
            return $this;
        }

        if ('class' === $name) {
            return $this->removeClass($values);
        }

        if ('style' === $name) {
            return $this->removeStyle($values);
        }

        $listValue = $this->attributes[$name] ?? '';
        $separator ??= self::ATTRIBUTE_SEPARATORS[$name] ?? ' ';
        $separatorTrimmed = trim($separator);

        if ('' === $separatorTrimmed || $separatorTrimmed === $separator) {
            $separatorRegex = preg_quote($separator, '/');
        } else {
            $separatorRegex = '\s*'.preg_quote($separatorTrimmed, '/').'\s*';
        }

        if (!\is_array($values)) {
            $values = preg_split("/$separatorRegex/", $values, -1, PREG_SPLIT_NO_EMPTY);
        }

        foreach ($values as $item) {
            $item = preg_quote($item, '/');
            $listValue = preg_replace("/$separatorRegex$item(?=$separatorRegex|$)|(?:^|\\G)$item(?:$separatorRegex|$)/", '', $listValue);
        }

        if ('' === $listValue) {
            $listValue = false;
        }

        return $this->set($name, $listValue);
    }

    /**
     * Add a single class ("foo") or multiple from a class string ("foo bar baz").
     *
     * If a falsy $condition is specified, the method is a no-op.
     *
     * @param string|array<string> $classes
     */
    public function addClass(array|string $classes, mixed $condition = true): self
    {
        if (!$this->test($condition)) {
            return $this;
        }

        if (\is_array($classes)) {
            $classes = implode(' ', $classes);
        }

        $this->attributes['class'] = implode(
            ' ',
            array_unique($this->split(($this->attributes['class'] ?? '').' '.$classes)),
        );

        if (empty($this->attributes['class'])) {
            unset($this->attributes['class']);
        }

        return $this;
    }

    /**
     * Remove a single class ("foo") or multiple from a class string ("foo bar baz").
     *
     * If a falsy $condition is specified, the method is a no-op.
     *
     * @param string|array<string> $classes
     */
    public function removeClass(array|string $classes, mixed $condition = true): self
    {
        if (!$this->test($condition)) {
            return $this;
        }

        if (\is_array($classes)) {
            $classes = implode(' ', $classes);
        }

        $this->attributes['class'] = implode(
            ' ',
            array_diff(
                $this->split($this->attributes['class'] ?? ''),
                $this->split($classes),
            ),
        );

        if (empty($this->attributes['class'])) {
            unset($this->attributes['class']);
        }

        return $this;
    }

    /**
     * Adds
     * - a single style ("color: red")
     * - or multiple styles from a style string ("color: red; background: blue")
     * - or a style array (['color' => 'red', 'background' => 'blue']).
     *
     * If a falsy $condition is specified, the method is a no-op.
     *
     * @param string|list<string>|array<int|string, string|int|float|bool|null> $styles
     */
    public function addStyle(array|string $styles, mixed $condition = true): self
    {
        if (!$this->test($condition)) {
            return $this;
        }

        $stylesToRemove = [];

        if (\is_array($styles)) {
            foreach ($styles as $prop => $value) {
                if (\is_string($prop)) {
                    if ('' === (string) $value) {
                        $stylesToRemove[] = $prop;
                        unset($styles[$prop]);
                    } else {
                        $styles[$prop] = "$prop:$value";
                    }
                }
            }

            $styles = implode(';', $styles);
        }

        if ($stylesToRemove) {
            $this->removeStyle($stylesToRemove);
        }

        $mergedStyles = [...$this->parseStyles($this->attributes['style'] ?? ''), ...$this->parseStyles($styles)];

        $this->attributes['style'] = $this->serializeStyles($mergedStyles);

        if (empty($this->attributes['style'])) {
            unset($this->attributes['style']);
        }

        return $this;
    }

    /**
     * Removes
     * - a single style ("color")
     * - or multiple styles from a style string ("color: red; background: blue")
     * - or a style list (['color', 'background'])
     * - or a style array (['color' => 'red', 'background' => 'blue']).
     *
     * If a falsy $condition is specified, the method is a no-op.
     *
     * @param string|list<string>|array<string, string> $styles
     */
    public function removeStyle(array|string $styles, mixed $condition = true): self
    {
        if (!$this->test($condition)) {
            return $this;
        }

        $styles = (array) $styles;

        foreach ($styles as $prop => $value) {
            if (\is_string($prop)) {
                $styles[$prop] = "$prop:$value";
            } elseif (!str_contains($value, ':')) {
                $styles[$prop] = "$value:";
            }
        }

        $styles = implode(';', $styles);

        $mergedStyles = array_diff_key(
            $this->parseStyles($this->attributes['style'] ?? ''),
            $this->parseStyles($styles),
        );

        $this->attributes['style'] = $this->serializeStyles($mergedStyles);

        if (empty($this->attributes['style'])) {
            unset($this->attributes['style']);
        }

        return $this;
    }

    /**
     * @deprecated Deprecated since Contao 6.0, to be removed in Contao 7.
     */
    public function setDoubleEncoding(bool $doubleEncoding): self
    {
        trigger_deprecation('contao/core-bundle', '6.0', 'Using "%s()" is a no-op and will no longer exist in Contao 7.', __METHOD__);

        return $this;
    }

    /**
     * Outputs the attributes as a string that is safe to be placed inside HTML tags.
     * The output will contain a leading space if $leadingSpace is set to true and
     * there is at least one property set, e.g. ' foo="bar" bar="42"'.
     */
    public function toString(bool $leadingSpace = true): string
    {
        $attributes = [];

        foreach ($this->attributes as $name => $value) {
            $name = (string) $name;

            // Special case if the attribute name starts with an equals sign and the previous
            // attribute was a boolean attribute
            if ('=' === $name[0] && !str_ends_with($attributes[\count($attributes) - 1] ?? '"', '"')) {
                $attributes[\count($attributes) - 1] .= '=""';
            }

            $attributes[] = '' !== $value ? \sprintf('%s="%s"', $name, $this->escapeValue($name, $value)) : $name;
        }

        $string = implode(' ', $attributes);

        return $leadingSpace && $string ? " $string" : $string;
    }

    /**
     * @return \Generator<string, string|false>
     */
    public function getIterator(): \Generator
    {
        foreach ($this->attributes as $name => $value) {
            yield (string) $name => $value;
        }
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->attributes[$offset]);
    }

    public function offsetGet(mixed $offset): mixed
    {
        if (!$this->offsetExists($offset)) {
            throw new \OutOfBoundsException(\sprintf('The attribute property "%s" does not exist.', $offset));
        }

        return $this->attributes[$offset];
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        $this->set($offset, $value);
    }

    public function offsetUnset(mixed $offset): void
    {
        unset($this->attributes[$offset]);
    }

    public function jsonSerialize(): object
    {
        // Ensure string keys by casting to object
        return (object) $this->attributes;
    }

    protected function validateAttributeName(string $name): void
    {
        static $validatedNames = [];

        if (!isset($validatedNames[$name])) {
            if (!preg_match('(^[^>\t\n\r\f /\x00][^>\t\n\r\f /\x00=]*$)u', $name)) {
                throw new \InvalidArgumentException(\sprintf('An HTML attribute name must be valid UTF-8 and not contain the characters >, /, = or whitespace, got "%s".', $name));
            }

            $validatedNames[$name] = true;

            if (\count($validatedNames) > self::VALIDATED_NAME_CACHE_LIMIT) {
                unset($validatedNames[array_key_first($validatedNames)]);
            }
        }
    }

    /**
     * Returns true if the argument is truthy.
     */
    protected function test(mixed $condition): bool
    {
        if ($condition instanceof \Stringable) {
            $condition = (string) $condition;
        }

        return (bool) $condition;
    }

    /**
     * @return array<string>
     */
    private function split(string $value): array
    {
        return array_filter(preg_split('/\s+/', $value));
    }

    private function mergeAttribute(string $name, \Stringable|bool|float|int|string|null $value, bool $trusted = false): void
    {
        if ('class' === $name && false !== $value && (!$trusted || isset($this->attributes[$name]))) {
            $this->addClass((string) $value);
        } elseif ('style' === $name && false !== $value && (!$trusted || isset($this->attributes[$name]))) {
            $this->addStyle((string) $value);
        } elseif ($trusted && false !== $value) {
            $this->attributes[$name] = (string) $value;
        } else {
            $this->set($name, $value);
        }
    }

    /**
     * Parse attributes from an attribute string like 'foo="bar" baz="42'.
     *
     * @return \Generator<string, string>
     */
    private function parseString(string $attributesString): \Generator
    {
        // Normalize to UTF-8 according to:
        // https://encoding.spec.whatwg.org/#utf-8
        // https://html.spec.whatwg.org/multipage/parsing.html#the-input-byte-stream
        // https://html.spec.whatwg.org/multipage/parsing.html#preprocessing-the-input-stream
        if (!preg_match('//u', $attributesString) || str_contains($attributesString, "\x00")) {
            $substituteCharacter = mb_substitute_character();
            mb_substitute_character(0xFFFD);

            $attributesString = mb_convert_encoding(str_replace("\x00", "\u{FFFD}", $attributesString), 'UTF-8', 'UTF-8');

            mb_substitute_character($substituteCharacter);
        }

        // Regular expression to match attributes according to
        // https://html.spec.whatwg.org/#before-attribute-name-state
        $attributeRegex = '(
            [\s/]*+                                    # Optional white space including slash
            ([^>\s/][^>\s/=]*+)                        # Attribute name
            \s*+                                       # Optional white space
            (?:
                =                                      # Assignment
                \s*+                                   # Optional white space
                (?|                                    # Value
                    "([^"]*)(?:"|$(*SKIP)(*FAIL))      # Double quoted value
                    |\'([^\']*)(?:\'|$(*SKIP)(*FAIL))  # Or single quoted value
                    |([^\s>]*+)                        # Or unquoted or missing value
                )                                      # Value end
            )?+                                        # Assignment is optional
            |>(*COMMIT)(*FAIL)                         # End of HTML tag
        )ix';

        preg_match_all($attributeRegex, $attributesString, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

        $usedNames = [];

        foreach ($matches as [1 => $name, 2 => $value]) {
            if (!isset($usedNames[$name = strtolower($name)])) {
                $usedNames[$name] = true;
                yield $name => html_entity_decode($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
            }
        }
    }

    private function escapeValue(string $name, string $value): string
    {
        static $escapedValues = [];

        if (!preg_match('//u', $value) || str_contains($value, "\x00")) {
            throw new \RuntimeException(\sprintf('The value of property "%s" is not a valid UTF-8 string.', $name));
        }

        $cacheKey = $value;

        if (isset($escapedValues[$cacheKey])) {
            return $escapedValues[$cacheKey];
        }

        $value = htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5);
        $value = str_replace(['{{', '}}'], ['&#123;&#123;', '&#125;&#125;'], $value);

        $escapedValues[$cacheKey] = $value;

        if (\count($escapedValues) > self::ESCAPED_VALUE_CACHE_LIMIT) {
            unset($escapedValues[array_key_first($escapedValues)]);
        }

        return $value;
    }

    /**
     * @return array<string, list<string>>
     */
    private function parseStyles(string $styles): array
    {
        // Regular expression to match declarations according to
        // https://www.w3.org/TR/css-syntax-3/#declaration-list-diagram
        $declarationRegex = '/
            (?:
                \\\.                              # Escape
                |"(?:\\\.|[^"\n])*+(?:"|\n|$)     # String token double quotes
                |\'(?:\\\.|[^\'\n])*+(?:\'|\n|$)  # String token single quotes
                |\{(?:(?R)|[^}])*+(?:}|$)         # {}-block
                |\[(?:(?R)|[^]])*+(?:]|$)         # []-block
                |\((?:(?R)|[^)])*+(?:\)|$)        # ()-block
                |\/\*(?:(?!\*\/).)*+(?:\*\/|$)    # Comment block
                |[^;{}\[\]()"\']                  # Anything else
            )++
        /ixs';

        // Regular expression to match an <ident-token> according to
        // https://www.w3.org/TR/css-syntax-3/#ident-token-diagram
        $propertyRegex = '/
            ^
            (?:
                \/\*                                # Comment start
                (?:(?!\*\/).)*+                     # Anything but comment end
                (?:\*\/|$(*SKIP)(*FAIL))            # Comment end
                |\s                                 # Or whitespace
            )*+
            (                                       # Match property name
                (?!\d)                              # Must not start with a digit
                (?!-\d)                             # Must not start with a dash followed by a digit
                -?+                                 # Optional leading dash
                (?:
                    [a-z0-9\x80-\xFF_-]
                    |\\\(?:[0-9a-f]{1,6}\s?|[^\n])  # Escape
                )++
            )
            (?:
                \/\*                                # Comment start
                (?:(?!\*\/).)*+                     # Anything but comment end
                (?:\*\/|$(*SKIP)(*FAIL))            # Comment end
                |\s                                 # Or whitespace
            )*+
            :                                       # Colon
        /ixs';

        preg_match_all($declarationRegex, $styles, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

        $result = [];

        foreach ($matches as [0 => $declaration]) {
            if (preg_match($propertyRegex, $declaration, $match)) {
                // Spacing according to https://www.w3.org/TR/cssom-1/#serialize-a-css-declaration
                $property = trim(substr($match[0], 0, -1), " \n\r\t\v\f");
                $value = trim(substr($declaration, \strlen($match[0])), " \n\r\t\v\f");
                $propertyDecoded = $this->decodeStyleProperty($match[1]);

                $result[$propertyDecoded][] = match (true) {
                    '' === $value && !str_starts_with($propertyDecoded, '--') => '',
                    default => "$property: $value;",
                };
            }
        }

        return $result;
    }

    private function decodeStyleProperty(string $property): string
    {
        // Decode an escaped code point according to
        // https://www.w3.org/TR/css-syntax-3/#consume-escaped-code-point
        $property = preg_replace_callback(
            '/\\\(?:([0-9a-f]{1,6}+\s?+)|([^\n]))/i',
            static fn ($match) => $match[2] ?? \IntlChar::chr(hexdec($match[1])),
            $property,
        );

        // Property names are case-insensitive except custom properties according to
        // https://www.w3.org/TR/css-syntax-3/#style-rule
        if (!str_starts_with($property, '--')) {
            $property = strtolower($property);
        }

        return $property;
    }

    /**
     * @param array<string, list<string>> $styles
     */
    private function serializeStyles(array $styles): string
    {
        // Serialize styles according to
        // https://www.w3.org/TR/cssom-1/#serialize-a-css-declaration-block
        return implode(' ', array_filter(array_merge(...array_values($styles))));
    }
}
