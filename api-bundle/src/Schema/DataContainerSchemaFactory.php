<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\ApiBundle\Schema;

use Contao\ApiBundle\DataContainer\DataContainerFieldContext;
use Contao\ApiBundle\DataContainer\DataContainerRelationDefinitionFactory;
use Contao\ApiBundle\DataContainer\DataContainerWidgetFactory;
use Contao\ApiBundle\Dto\DataContainerMove;
use Contao\ApiBundle\Dto\DataContainerRecord;
use Contao\ApiBundle\Relation\RelationResolverInterface;
use Contao\ApiBundle\Widget\FilterableWidgetConverterInterface;
use Contao\ApiBundle\Widget\FilterDateTime;
use Contao\ApiBundle\Widget\WidgetConverterInterface;
use Contao\ApiBundle\Widget\WidgetConverterRegistry;
use Contao\Controller;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\DC_Table;
use Contao\System;
use Contao\Validator as ContaoValidator;
use Symfony\Component\Translation\LocaleSwitcher;

final class DataContainerSchemaFactory
{
    public function __construct(
        private readonly ContaoFramework $framework,
        private readonly WidgetConverterRegistry $converters,
        private readonly RelationResolverInterface $relationResolver,
        private readonly LocaleSwitcher $localeSwitcher,
        private readonly DataContainerRelationDefinitionFactory $relationDefinitionFactory,
        private readonly DataContainerWidgetFactory $widgetFactory,
    ) {
    }

    /**
     * @return array{
     *     type: 'object',
     *     properties: array<string, array<string, mixed>>,
     *     additionalProperties: bool
     * }
     */
    public function create(string $table): array
    {
        $this->framework->initialize();

        try {
            return $this->localeSwitcher->runWithLocale('en', fn () => $this->createTableSchema($table));
        } finally {
            $system = $this->framework->getAdapter(System::class);
            $system->loadLanguageFile('default');
            $system->loadLanguageFile($table);
        }
    }

    /**
     * @return array{
     *     type: 'object',
     *     properties: array<string, array<string, mixed>>,
     *     additionalProperties: bool
     * }
     */
    private function createTableSchema(string $table): array
    {
        $this->framework->getAdapter(Controller::class)->loadDataContainer($table);
        $this->framework->getAdapter(System::class)->loadLanguageFile('default');
        $this->framework->getAdapter(System::class)->loadLanguageFile($table);

        $properties = [];

        $dc = new \ReflectionClass(DC_Table::class)->newInstanceWithoutConstructor();
        $dc->strTable = $table;

        foreach ($GLOBALS['TL_DCA'][$table]['fields'] ?? [] as $fieldName => $config) {
            $fieldName = (string) $fieldName;
            $field = new DataContainerFieldContext(\is_array($config) ? $config : [], $table, $fieldName);
            $schema = $this->createFieldSchema($this->widgetFactory->resolve($field, $dc));

            if ([] === $schema) {
                continue;
            }

            $properties[$fieldName] = $schema;
        }

        // Mandatory fields depend on the active palette and are validated by the widgets
        return [
            'type' => 'object',
            'properties' => $properties,
            'additionalProperties' => false,
        ];
    }

    public function createOperationSchemas(string $table): array
    {
        $schema = $this->create($table);

        return [
            'read' => $this->projectSchema($schema, 'read'),
            'create' => $this->projectSchema($schema, 'create'),
            'update' => $this->projectSchema($schema, 'update'),
            'move' => DataContainerMove::SCHEMA,
        ];
    }

    /**
     * Create a child widget schema without treating its name as a record metadata field.
     */
    public function createWidgetSchema(array $config): array
    {
        $converter = $this->converters->get($config);

        return $converter ? $this->createSchema(new DataContainerFieldContext($config), $converter) : [];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function createFilterSchema(string $table, array $recordSchema): array
    {
        $filter = [];

        foreach ($GLOBALS['TL_DCA'][$table]['fields'] ?? [] as $field => $config) {
            if (!($config['filter'] ?? false)) {
                continue;
            }

            $schema = $recordSchema['properties'][$field] ?? [];

            // The API layer replaces the identifier of a relation with its IRI
            $filter[$field] = isset(($schema['items'] ?? $schema)['properties']['iri'])
                ? ['type' => 'string', 'format' => 'iri-reference']
                : $this->createFieldFilterSchema($this->resolveFieldConfig($table, (string) $field), $schema);
        }

        return $filter;
    }

    public function resolveFieldConfig(string $table, string $field): array
    {
        $config = $GLOBALS['TL_DCA'][$table]['fields'][$field] ?? [];

        return $this->widgetFactory->resolve(new DataContainerFieldContext(\is_array($config) ? $config : [], $table, $field))->config;
    }

    /**
     * The filter value is defined by the widget converter of the field. A field
     * without one is filtered by a date-time if it has a back end date filter.
     */
    public function createFieldFilterSchema(array $config, array $schema): array
    {
        $schema = \is_array($schema['items'] ?? null) ? $schema['items'] : $schema;
        $converter = $this->converters->get($config);

        if ($converter instanceof FilterableWidgetConverterInterface) {
            return $converter->getFilterSchema($config, $schema);
        }

        return FilterDateTime::getPeriodSchema($config) ?? ['type' => 'string'];
    }

    private function projectSchema(array $schema, string $operation): array
    {
        foreach ($schema['properties'] as $field => $property) {
            $excluded = 'read' === $operation
                ? ($property['writeOnly'] ?? false)
                : ($property['readOnly'] ?? false) || \in_array($field, 'create' === $operation ? ['ptable', 'sorting'] : ['pid', 'ptable', 'sorting'], true);

            if ($excluded) {
                unset($schema['properties'][$field]);
            }
        }

        if ([] === $schema['properties']) {
            unset($schema['properties']);
        }

        return $schema;
    }

    /**
     * @return array<string, mixed>
     */
    private function createFieldSchema(DataContainerFieldContext $field): array
    {
        $converter = $this->converters->get($field->config);

        if (!$converter && (isset($field->config['inputType']) || !\in_array($field->name, DataContainerRecord::METADATA_FIELDS, true))) {
            return [];
        }

        $schema = $this->createSchema($field, $converter);

        if (\in_array($field->name, ['id', 'tstamp'], true)) {
            $schema['readOnly'] = true;
        }

        if (\in_array($field->name, ['pid', 'ptable', 'sorting'], true)) {
            $schema['description'] = trim(($schema['description'] ?? '').' Use the move operation to change the parent or position of an existing record.');
        }

        if ('id' === $field->name) {
            $schema = $this->createRelationSchema($schema);
        }

        if ('tstamp' === $field->name) {
            $schema = $this->createDateTimeSchema($schema);
        }

        return $schema;
    }

    private function createSchema(DataContainerFieldContext $field, WidgetConverterInterface|null $converter): array
    {
        $config = $field->config;
        $sql = \is_array($config['sql'] ?? null) ? $config['sql'] : [];
        $schema = $this->createValueSchema($config, $sql);

        if ($config['eval']['multiple'] ?? false) {
            $schema = ['type' => 'array', 'items' => $schema ?: ['type' => 'string']];
        }

        if ($converter) {
            $schema = $converter->getSchema($config, $schema);
        }

        $schema += $this->createLabelSchema($config['label'] ?? null);

        if ($this->isRelationField($field)) {
            $schema = $this->createRelationSchema($schema);
        }

        $schema = array_replace($schema, $config['api']['schema'] ?? []);

        if (($config['eval']['readonly'] ?? false) || ($config['eval']['disabled'] ?? false)) {
            $schema['readOnly'] = true;
        }

        return $schema;
    }

    /**
     * @return array{title?: string, description?: string}
     */
    private function createLabelSchema(mixed $label): array
    {
        $label = \is_array($label) ? array_values(\array_slice($label, 0, 2)) : [$label];
        $schema = [];

        foreach (['title', 'description'] as $index => $key) {
            $part = $label[$index] ?? null;

            if (\is_string($part) && '' !== ($part = trim(strip_tags($part)))) {
                $schema[$key] = $part;
            }
        }

        return $schema;
    }

    private function isRelationField(DataContainerFieldContext $field): bool
    {
        foreach ($this->relationDefinitionFactory->createForSchema($field) as $relation) {
            if ($this->relationResolver->supports($relation)) {
                return true;
            }
        }

        return false;
    }

    private function createRelationSchema(array $schema): array
    {
        $referenceSchema = [
            'type' => ['object', 'null'],
            'required' => ['iri'],
            'properties' => [
                'id' => ['type' => ['integer', 'string'], 'readOnly' => true],
                'iri' => ['type' => 'string', 'format' => 'iri-reference'],
            ],
            'additionalProperties' => false,
        ];

        if ('array' === ($schema['type'] ?? null)) {
            $schema['items'] = $referenceSchema;

            return $schema;
        }

        unset($schema['enum'], $schema['default'], $schema['maxLength'], $schema['minLength'], $schema['pattern'], $schema['format']);

        return $referenceSchema + $schema;
    }

    private function createValueSchema(array $config, array $sql): array
    {
        $schema = [];
        $eval = $config['eval'] ?? [];
        $rgxp = isset($eval['rgxp']) ? (string) $eval['rgxp'] : null;

        if (\in_array($rgxp, ['date', 'time', 'datim'], true)) {
            $schema = $this->createDateTimeSchema($schema);
        } elseif (null !== ($type = $this->guessType($config, $sql))) {
            $schema['type'] = $type;
        }

        if ('string' === ($schema['type'] ?? null)) {
            $schema += $this->createStringSchema($config, $sql);
        }

        if ('boolean' !== ($schema['type'] ?? null) && $choices = $this->normalizeChoices($config, $schema['type'] ?? null)) {
            $schema['enum'] = $choices;
        }

        if (null !== $rgxp) {
            $schema += $this->getFormatForRgxp($rgxp);
        }

        if (isset($sql['default'])) {
            $schema['default'] = 'date-time' === ($schema['format'] ?? null)
                ? ($sql['default'] ? date(\DateTimeInterface::ATOM, (int) $sql['default']) : null)
                : $sql['default'];
        }

        $virtual = !($config['sql'] ?? null) && ($config['targetColumn'] ?? null);

        if ((false === ($sql['notnull'] ?? true) || $virtual) && !($eval['multiple'] ?? false) && \is_string($schema['type'] ?? null)) {
            $schema['type'] = [$schema['type'], 'null'];

            if (isset($schema['enum'])) {
                $schema['enum'][] = null;
            }
        }

        return $schema;
    }

    private function createDateTimeSchema(array $schema): array
    {
        $schema = ['type' => ['string', 'null'], 'format' => 'date-time'] + $schema;

        if (isset($schema['default'])) {
            $schema['default'] = $schema['default'] ? date(\DateTimeInterface::ATOM, (int) $schema['default']) : null;
        }

        return $schema;
    }

    /**
     * @return array{maxLength?: int, minLength?: int, contentMediaType?: string}
     */
    private function createStringSchema(array $config, array $sql): array
    {
        $schema = [];
        $eval = $config['eval'] ?? [];

        if (isset($sql['length']) && \is_int($sql['length'])) {
            $schema['maxLength'] = $sql['length'];
        }

        if (isset($eval['maxlength']) && is_numeric($eval['maxlength'])) {
            $schema['maxLength'] = (int) $eval['maxlength'];
        }

        if (isset($eval['minlength']) && is_numeric($eval['minlength'])) {
            $schema['minLength'] = (int) $eval['minlength'];
        }

        if ($eval['allowHtml'] ?? null) {
            $schema['contentMediaType'] = 'text/html';
        }

        return $schema;
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $sql
     */
    private function guessType(array $config, array $sql): string|null
    {
        if (isset($sql['type'])) {
            return match ($sql['type']) {
                'boolean' => 'boolean',
                'integer', 'smallint', 'bigint' => 'integer',
                'decimal', 'float', 'double', 'numeric', 'real' => 'number',
                'array', 'json' => 'array',
                default => 'string',
            };
        }

        if (isset($config['inputType']) || (isset($config['options']) && \is_array($config['options']))) {
            return 'string';
        }

        return null;
    }

    /**
     * @return list<scalar>
     */
    private function normalizeChoices(array $config, mixed $type): array
    {
        $options = $config['options'] ?? null;

        if (!\is_array($options)) {
            return [];
        }

        $eval = $config['eval'] ?? [];
        $isAssociative = ($eval['isAssociative'] ?? false) || !array_is_list($options);
        $normalized = [];

        foreach ($options as $key => $label) {
            // An option group decides on its own whether it is associative (see
            // Widget::getAttributesFromDca())
            $group = \is_array($label) ? $label : [$key => $label];
            $isAssociativeGroup = \is_array($label) ? !array_is_list($label) : $isAssociative;

            foreach ($group as $groupKey => $groupLabel) {
                if (!\is_scalar($groupLabel)) {
                    continue;
                }

                $choice = $isAssociativeGroup ? $groupKey : $groupLabel;
                $normalized[] = 'string' === $type ? (string) $choice : $choice;
            }
        }

        // The widget accepts an empty value if the field is not mandatory
        if ([] !== $normalized && 'string' === $type && !($eval['multiple'] ?? false) && !($eval['mandatory'] ?? false) && !\in_array('', $normalized, true)) {
            $normalized[] = '';
        }

        return $normalized;
    }

    /**
     * @return array<string, mixed>
     */
    private function getFormatForRgxp(string $rgxp): array
    {
        return match ($rgxp) {
            'email' => ['format' => 'email'],
            'digit' => ['pattern' => ContaoValidator::REGEXP_NUMERIC],
            'natural' => ['pattern' => ContaoValidator::REGEXP_DIGIT],
            'prcnt' => ['minimum' => 0, 'maximum' => 100],
            'alpha' => ['pattern' => ContaoValidator::REGEXP_ALPHA],
            'alnum' => ['pattern' => ContaoValidator::REGEXP_ALNUM],
            default => [],
        };
    }
}
