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
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * Register the validator with the "contao.filesystem.metadata_validator" tag. Set
 * the "filesystem" attribute to the canonical filesystem name. All views of that
 * filesystem share the same validators.
 *
 * @experimental
 */
interface MetadataValidatorInterface
{
    /**
     * Validate the logical changes of one DBAFS using its canonical filesystem path.
     * The snapshots only contain metadata for this DBAFS.
     */
    public function validate(PathReference $path, MetadataChangeSet $changeSet): ConstraintViolationListInterface;
}
