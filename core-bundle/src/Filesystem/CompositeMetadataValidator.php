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

use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataChangeSet;
use Contao\CoreBundle\Filesystem\Reference\PathReference;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * @internal
 */
final readonly class CompositeMetadataValidator implements MetadataValidatorInterface
{
    /**
     * @param array<string, list<\Closure(): MetadataValidatorInterface>> $validators Validators indexed by filesystem identity
     */
    public function __construct(private array $validators = [])
    {
    }

    public function validate(PathReference $path, MetadataChangeSet $changeSet): ConstraintViolationListInterface
    {
        $violations = new ConstraintViolationList();

        foreach ($this->validators[$path->identity] ?? [] as $getValidator) {
            $violations->addAll($getValidator()->validate($path, $changeSet));
        }

        return $violations;
    }
}
