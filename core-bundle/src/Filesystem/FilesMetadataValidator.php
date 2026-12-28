<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Filesystem;

use Contao\CoreBundle\File\Metadata;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataChangeSet;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataChangeType;
use Contao\CoreBundle\Filesystem\Reference\PathReference;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * @experimental
 */
final class FilesMetadataValidator implements MetadataValidatorInterface
{
    /**
     * @var array<string, list<Constraint>>
     */
    private array $fields = [];

    public function __construct(private readonly ValidatorInterface $validator)
    {
    }

    public static function createWithDefaults(ValidatorInterface $validator): self
    {
        $metadataValidator = new self($validator);

        foreach ([Metadata::VALUE_TITLE => 255, Metadata::VALUE_ALT => 255, Metadata::VALUE_URL => 2048] as $field => $max) {
            $metadataValidator->addField($field, new Assert\Sequentially([new Assert\Type('string'), new Assert\Length(max: $max)]));
        }

        $metadataValidator->addField(Metadata::VALUE_CAPTION, new Assert\Type('string'));
        $metadataValidator->addField(Metadata::VALUE_DESCRIPTION, new Assert\Type('string'));
        $metadataValidator->addField(
            Metadata::VALUE_LICENSE,
            new Assert\Sequentially([
                new Assert\Type('string'),
                new Assert\Regex('#(^$|^{{link_url::.+$|^https?://.+$)#'),
                new Assert\Length(max: 255),
            ]),
        );

        return $metadataValidator;
    }

    /**
     * Constraints apply to each created or updated value, including explicit nulls.
     */
    public function addField(string $field, Constraint ...$constraints): void
    {
        $this->fields[$field] = [...($this->fields[$field] ?? []), ...$constraints];
    }

    public function validate(PathReference $path, MetadataChangeSet $changeSet): ConstraintViolationListInterface
    {
        $violations = new ConstraintViolationList();

        foreach ($changeSet->changes as $change) {
            if (MetadataChangeType::delete === $change->type || !isset($this->fields[$change->field])) {
                continue;
            }

            $propertyPath = '['.$change->field.']';

            if (null !== $change->locale) {
                $propertyPath .= '['.$change->locale.']';
            }

            // Symfony validates an object only once per context, even if several
            // translations share it.
            $context = $this->validator->startContext($changeSet->after);
            $context->atPath($propertyPath)->validate($change->after, $this->fields[$change->field]);

            $violations->addAll($context->getViolations());
        }

        return $violations;
    }
}
