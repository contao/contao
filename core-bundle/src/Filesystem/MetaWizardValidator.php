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
use Contao\CoreBundle\File\MetadataBag;
use Contao\CoreBundle\Util\DeprecationHelper;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * @internal Only for the MetaWizard widget
 */
final readonly class MetaWizardValidator
{
    public function __construct(private MetadataValidatorInterface $validator)
    {
    }

    public function validate(string $path, array $current, array $proposed): ConstraintViolationListInterface
    {
        DeprecationHelper::triggerIfCalledFromOutside('contao/core-bundle', '6.1', 'Calling the internal MetaWizard validator from outside Contao is deprecated.');

        return $this->validator->validate(new MetadataUpdate($path, $this->createMetadata($current), $this->createMetadata($proposed)));
    }

    private function createMetadata(array $localized): ExtraMetadata
    {
        unset($localized['language']);

        $values = array_map(static fn (array $fields) => new Metadata($fields), array_filter($localized, is_array(...)));

        return new ExtraMetadata(['localized' => new MetadataBag($values)]);
    }
}
