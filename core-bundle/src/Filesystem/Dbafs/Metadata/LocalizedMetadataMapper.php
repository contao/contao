<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Filesystem\Dbafs\Metadata;

use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\FilesModel;
use Contao\StringUtil;

/**
 * Maps the localized fields stored together in tl_files.meta. Use a dedicated
 * mapper for value objects that need conversion to and from database values.
 *
 * @experimental
 */
final class LocalizedMetadataMapper implements MetadataMapperInterface
{
    /**
     * @var array<string, MetadataField>
     */
    private array $fields = [];

    public function __construct(private readonly ContaoFramework $framework)
    {
    }

    /**
     * Explicit declarations take precedence over the string type inferred from the
     * DCA. Register them before the DBAFS resolves its fields.
     */
    public function addField(MetadataField $field): void
    {
        if (!$field->type instanceof Localized) {
            throw new \InvalidArgumentException(\sprintf('The field "%s" must be localized.', $field->name));
        }

        if (isset($this->fields[$field->name])) {
            throw new \LogicException(\sprintf('The metadata field "%s" is already mapped.', $field->name));
        }

        $this->fields[$field->name] = $field;
    }

    public function getFields(): iterable
    {
        yield from $this->fields;

        $this->framework->initialize();

        foreach ($this->framework->getAdapter(FilesModel::class)->getMetaFields() as $name) {
            if (!isset($this->fields[$name])) {
                yield new MetadataField($name, Localized::of('string'));
            }
        }
    }

    public function getColumns(): array
    {
        return ['meta'];
    }

    public function fromDatabase(array $row): ExtraMetadata
    {
        return new ExtraMetadata()->withTranslations(StringUtil::deserialize($row['meta'] ?? null, true));
    }

    public function toDatabase(ExtraMetadata $metadata): array
    {
        $translations = $metadata->getTranslations();

        // StringUtil::deserialize() rejects objects in the entire column.
        array_walk_recursive(
            $translations,
            static function (mixed $value): void {
                if (null !== $value && !\is_scalar($value)) {
                    throw new \InvalidArgumentException(\sprintf('Cannot store %s in tl_files.meta.', get_debug_type($value)));
                }
            },
        );

        return ['meta' => serialize($translations)];
    }
}
