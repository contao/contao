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

/**
 * Describes a LocalizedValue<T> where T is the PHP type of each translation.
 *
 * @experimental
 */
final readonly class Localized
{
    private function __construct(public string $valueType)
    {
    }

    public static function of(string $valueType): self
    {
        return new self($valueType);
    }
}
