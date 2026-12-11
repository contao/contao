<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Fixtures\Entity;

use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\Table;

#[Table(name: 'foo_translation')]
#[Entity]
class FooTranslation
{
    public function __construct(
        #[Id]
        #[ManyToOne(targetEntity: Foo::class)]
        private Foo $record,
        #[Id]
        #[Column(type: 'string')]
        private string $locale,
    ) {
    }
}
