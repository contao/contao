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

use Symfony\Component\Filesystem\Path;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * @internal
 */
final class CompositeMetadataValidator implements MetadataValidatorInterface
{
    /**
     * @param array<string, array<string, \Closure(): MetadataValidatorInterface>> $validators Validators indexed by filesystem prefix and service ID
     */
    public function __construct(private readonly array $validators)
    {
    }

    public function validate(MetadataUpdate $update): ConstraintViolationListInterface
    {
        $matching = [];

        // Match the resolved path and run each service once across overlapping filesystems
        foreach ($this->validators as $prefix => $services) {
            if (Path::isBasePath("/$prefix", "/$update->path")) {
                $matching += $services;
            }
        }

        $violations = new ConstraintViolationList();

        foreach ($matching as $getValidator) {
            $violations->addAll($getValidator()->validate($update));
        }

        return $violations;
    }
}
