<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Api\Widget;

use Contao\ApiBundle\Exception\InvalidInputException;
use Contao\ApiBundle\Relation\VirtualFilesystemRelationDefinition;
use Contao\ApiBundle\Widget\FilterableWidgetConverterInterface;
use Contao\ApiBundle\Widget\FilterDateTime;
use Contao\ApiBundle\Widget\RelationAwareWidgetConverterInterface;
use Contao\CheckBox;
use Contao\CheckBoxWizard;
use Contao\ChmodTable;
use Contao\CoreBundle\Widget\DateValueFormatter;
use Contao\CudTable;
use Contao\FileTree;
use Contao\ImageSize;
use Contao\InputUnit;
use Contao\KeyValueWizard;
use Contao\ListWizard;
use Contao\MetaWizard;
use Contao\ModuleWizard;
use Contao\OptionWizard;
use Contao\PageTree;
use Contao\Password;
use Contao\Picker;
use Contao\RadioButton;
use Contao\RadioTable;
use Contao\RootPageDependentSelect;
use Contao\SectionWizard;
use Contao\SelectMenu;
use Contao\StringUtil;
use Contao\TableWizard;
use Contao\TextArea;
use Contao\TextField;
use Contao\TimePeriod;

final class CoreWidgetConverter implements RelationAwareWidgetConverterInterface, FilterableWidgetConverterInterface
{
    // Match RootPageDependentSelect before SelectMenu because its value is a map.
    // RowWizard has its own converter for delegating to child widgets. Uploads need
    // file requests and SerpPreview has no submitted value.
    private const WIDGET_TYPES = [
        CheckBoxWizard::class,
        ChmodTable::class,
        CudTable::class,
        ImageSize::class,
        InputUnit::class,
        KeyValueWizard::class,
        ListWizard::class,
        MetaWizard::class,
        ModuleWizard::class,
        OptionWizard::class,
        Picker::class,
        RadioTable::class,
        RootPageDependentSelect::class,
        SectionWizard::class,
        TableWizard::class,
        TimePeriod::class,
        FileTree::class,
        PageTree::class,
        CheckBox::class,
        Password::class,
        TextField::class,
        TextArea::class,
        SelectMenu::class,
        RadioButton::class,
    ];

    public function __construct(private readonly DateValueFormatter $dateValueFormatter)
    {
    }

    public function supports(array $config): bool
    {
        return null !== $this->getWidgetType($config);
    }

    public function getRelation(array $config): VirtualFilesystemRelationDefinition|null
    {
        return FileTree::class === $this->getWidgetType($config) ? VirtualFilesystemRelationDefinition::forUuid('files') : null;
    }

    public function getSchema(array $config, array $schema): array
    {
        if (null !== ($structured = $this->getStructuredSchema($config))) {
            return $structured;
        }

        $multiple = $config['eval']['multiple'] ?? false;

        return match ($this->getWidgetType($config)) {
            FileTree::class => $this->getFileTreeSchema($schema, $multiple),
            PageTree::class, Picker::class => array_replace($schema, $multiple ? ['type' => 'array', 'items' => ['type' => 'integer']] : ['type' => 'integer']),
            CheckBoxWizard::class => ['type' => 'array', 'items' => $schema['items'] ?? $schema ?: ['type' => 'string']],
            RadioTable::class => $schema ?: ['type' => 'string'],
            CheckBox::class => $multiple ? $schema : $this->getBooleanSchema($schema),
            Password::class => array_replace($schema, ['writeOnly' => true]),
            default => array_replace(['type' => 'string'], $schema),
        };
    }

    public function convertToApiValue(mixed $value, array $config, array $schema): mixed
    {
        if ($this->isNestedList($config)) {
            return $this->convertListRows($this->decodeArray($value, $config));
        }

        if (null !== $this->getStructuredSchema($config)) {
            return $this->convertStructure($this->decodeArray($value, $config), $schema, false);
        }

        if ('array' === ($schema['type'] ?? null)) {
            $values = $this->decodeArray($value, $config);

            return array_map(fn ($item) => $this->convertToApiValue($item, $config, $schema['items'] ?? []), $values);
        }

        if ('date-time' === ($schema['format'] ?? null)) {
            return $value ? date(\DateTimeInterface::ATOM, (int) $value) : null;
        }

        $types = (array) ($schema['type'] ?? null);

        if (null === $value && \in_array('null', $types, true)) {
            return null;
        }

        $value = match ($types[0] ?? null) {
            'boolean' => (bool) $value,
            'integer' => (int) $value,
            'number' => (float) $value,
            'string' => (string) $value,
            default => $value,
        };

        if ('url' === ($config['eval']['rgxp'] ?? null) && \is_string($value)) {
            $value = str_replace('|urlattr}}', '}}', $value);
        }

        return match ($this->getWidgetType($config)) {
            FileTree::class => $this->convertFileReference($value, false !== ($config['eval']['binary'] ?? true)),
            default => $value,
        };
    }

    public function convertToFormValue(mixed $value, array $config, array $schema): mixed
    {
        if ($this->isNestedList($config)) {
            return $this->convertListRows($value);
        }

        if (null !== $this->getStructuredSchema($config)) {
            return $this->convertStructure($value, $schema, true);
        }

        if (null === $value || false === $value) {
            return '';
        }

        if (\is_array($value)) {
            $values = array_map(fn ($item) => $this->convertToFormValue($item, $config, $schema['items'] ?? []), $value);

            return match ($this->getWidgetType($config)) {
                FileTree::class, PageTree::class, Picker::class => implode(',', $values),
                default => $values,
            };
        }

        if ('date-time' === ($schema['format'] ?? null)) {
            $value = new \DateTimeImmutable((string) $value)->getTimestamp();
        }

        return $this->dateValueFormatter->format($value, $config['eval']['rgxp'] ?? '') ?? (string) $value;
    }

    public function getFilterSchema(array $config, array $schema): array
    {
        if ($period = FilterDateTime::getPeriodSchema($config)) {
            return $period;
        }

        if ('date-time' === ($schema['format'] ?? null)) {
            return ['type' => 'string', 'format' => 'date-time'];
        }

        if ('boolean' === ($schema['type'] ?? null)) {
            return ['type' => 'boolean'];
        }

        $choices = array_map(strval(...), array_filter($schema['enum'] ?? [], is_scalar(...)));

        return ['type' => 'string'] + ($choices ? ['examples' => array_values($choices)] : []);
    }

    public function convertToFilterValue(string $value, array $config, array $schema): string
    {
        if ('boolean' === $schema['type']) {
            return match (filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE)) {
                true => '1',
                false => '',
                null => throw new InvalidInputException('Use true or false.'),
            };
        }

        if ('date-time' === ($schema['format'] ?? null)) {
            return (string) FilterDateTime::toTimestamp($value);
        }

        return $value;
    }

    private function getStructuredSchema(array $config): array|null
    {
        $string = ['type' => 'string'];
        $strings = ['type' => 'array', 'items' => $string];

        return match ($this->getWidgetType($config)) {
            ListWizard::class => $this->isNestedList($config) ? ['type' => 'array', 'items' => $this->getListRowSchema()] : $strings,
            ChmodTable::class, CudTable::class => $strings,
            TableWizard::class => ['type' => 'array', 'items' => $strings],
            InputUnit::class, TimePeriod::class => $this->getObjectSchema(['value' => 'string', 'unit' => 'string']),
            KeyValueWizard::class => ['type' => 'array', 'items' => $this->getObjectSchema(['key' => 'string', 'value' => 'string'])],
            OptionWizard::class => ['type' => 'array', 'items' => $this->getObjectSchema(['value' => 'string', 'label' => 'string', 'default' => 'boolean', 'group' => 'boolean'])],
            ModuleWizard::class => ['type' => 'array', 'items' => $this->getObjectSchema(['mod' => 'string', 'col' => 'string', 'enable' => 'boolean'])],
            SectionWizard::class => ['type' => 'array', 'items' => $this->getObjectSchema(['title' => 'string', 'id' => 'string', 'template' => 'string', 'position' => 'string'])],
            MetaWizard::class => ['type' => 'object', 'additionalProperties' => ['type' => 'object', 'additionalProperties' => $string]],
            RootPageDependentSelect::class => ['type' => 'object', 'additionalProperties' => $string],
            ImageSize::class => $this->getImageSizeSchema(),
            default => null,
        };
    }

    private function getImageSizeSchema(): array
    {
        return [
            'type' => 'array',
            'description' => 'A three-item tuple. Set an optional width and height with a resize mode, or leave both dimensions empty and provide an image size reference.',
            'prefixItems' => [
                [
                    'type' => 'string',
                    'title' => 'Optional width',
                    'description' => 'Optional target width in pixels as a decimal string. Use an empty string when an image size reference supplies the dimensions.',
                    'pattern' => '^\d*$',
                    'examples' => ['800'],
                ],
                [
                    'type' => 'string',
                    'title' => 'Optional height',
                    'description' => 'Optional target height in pixels as a decimal string. Use an empty string when an image size reference supplies the dimensions.',
                    'pattern' => '^\d*$',
                    'examples' => ['600'],
                ],
                [
                    'type' => 'string',
                    'title' => 'Resize mode or image size reference',
                    'description' => 'A resize mode such as "proportional", "box" or "crop", the integer ID of a database image size record encoded as a decimal string, a string identifier for a configuration-based image size, or an empty string.',
                    'examples' => ['crop', '42', 'content_teaser'],
                ],
            ],
            'items' => false,
            'minItems' => 3,
            'maxItems' => 3,
        ];
    }

    private function getListRowSchema(): array
    {
        return [
            'anyOf' => [
                ['type' => 'string'],
                [
                    'type' => 'object',
                    'properties' => [
                        'item' => ['type' => 'string'],
                        'list' => ['type' => 'array', 'description' => 'Nested rows with the same structure as the outer list.'],
                    ],
                    'additionalProperties' => false,
                ],
            ],
        ];
    }

    private function convertListRows(mixed $rows): array
    {
        $converted = [];

        foreach ((array) $rows as $row) {
            if (!\is_array($row) && !\is_object($row)) {
                $converted[] = (string) $row;
                continue;
            }

            $row = (array) $row;
            $converted[] = ['item' => (string) ($row['item'] ?? ''), 'list' => $this->convertListRows($row['list'] ?? [])];
        }

        return $converted;
    }

    private function isNestedList(array $config): bool
    {
        return ListWizard::class === $this->getWidgetType($config) && ($config['eval']['nesting'] ?? false);
    }

    private function getObjectSchema(array $types): array
    {
        $properties = [];

        foreach ($types as $name => $type) {
            $properties[$name] = ['type' => $type, 'default' => 'boolean' === $type ? false : ''];
        }

        return ['type' => 'object', 'properties' => $properties, 'additionalProperties' => false];
    }

    private function convertStructure(mixed $value, array $schema, bool $form): mixed
    {
        if ('object' === ($schema['type'] ?? null)) {
            $values = (array) $value;
            $converted = [];

            foreach ($schema['properties'] ?? [] as $key => $property) {
                $values[$key] ??= $property['default'] ?? '';
            }

            foreach ($values as $key => $item) {
                $property = $schema['properties'][$key] ?? $schema['additionalProperties'] ?? [];
                $converted[$key] = $this->convertStructure($item, \is_array($property) ? $property : [], $form);
            }

            // Preserve JSON objects, including empty maps and maps with numeric keys
            return $form ? $converted : (object) $converted;
        }

        if ('array' === ($schema['type'] ?? null)) {
            $values = array_values((array) $value);

            foreach ($schema['prefixItems'] ?? [] as $key => $itemSchema) {
                $values[$key] ??= $itemSchema['default'] ?? '';
            }

            foreach ($values as $key => $item) {
                $values[$key] = $this->convertStructure($item, $schema['prefixItems'][$key] ?? $schema['items'], $form);
            }

            return $values;
        }

        if ($form) {
            return null === $value || false === $value ? '' : (string) $value;
        }

        return match ($schema['type'] ?? null) {
            'boolean' => (bool) $value,
            'integer' => (int) $value,
            'number' => (float) $value,
            default => (string) $value,
        };
    }

    private function getFileTreeSchema(array $schema, bool $multiple): array
    {
        // The storage length describes binary UUIDs, not their API string representation
        unset($schema['maxLength']);

        return array_replace(
            $schema,
            $multiple
                ? ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'uuid']]
                : ['type' => ['string', 'null'], 'format' => 'uuid'],
        );
    }

    private function getBooleanSchema(array $schema): array
    {
        unset($schema['maxLength'], $schema['minLength']);

        $schema['type'] = 'boolean';

        return $schema;
    }

    private function convertFileReference(mixed $value, bool $binary): mixed
    {
        return match (true) {
            '' === $value, "\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0" === $value => null,
            $binary && \is_string($value) && 16 === \strlen($value) => StringUtil::binToUuid($value),
            default => $value,
        };
    }

    private function getWidgetType(array $config): string|null
    {
        $widget = $GLOBALS['BE_FFL'][$config['inputType'] ?? ''] ?? null;

        if (!\is_string($widget)) {
            return null;
        }

        return array_find(self::WIDGET_TYPES, static fn ($type) => is_a($widget, $type, true));
    }

    private function decodeArray(mixed $value, array $config): array
    {
        if (null === $value || '' === $value) {
            return [];
        }

        if (!\is_string($value)) {
            return $value;
        }

        return match (true) {
            'json' === ($config['sql']['type'] ?? null) => json_decode($value, true, 512, JSON_THROW_ON_ERROR),
            isset($config['eval']['csv']) => StringUtil::trimsplit($config['eval']['csv'], $value),
            default => StringUtil::deserialize($value, true),
        };
    }
}
