<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\FaqBundle;

use Contao\CoreBundle\Security\User\BackendUserFactory;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

class ContaoFaqBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        BackendUserFactory::registerPermissionFields($container, 'faqs');
    }

    public function getPath(): string
    {
        return \dirname(__DIR__);
    }
}
