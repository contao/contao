<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Fixtures\AsModel\InvalidBundle\Model;

use Contao\CoreBundle\DependencyInjection\Attribute\AsModel;

#[AsModel('tl_invalid')]
class InvalidModel
{
}
