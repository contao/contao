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

use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * @experimental
 */
interface MetadataValidatorInterface
{
    public function validate(MetadataUpdate $update): ConstraintViolationListInterface;
}
