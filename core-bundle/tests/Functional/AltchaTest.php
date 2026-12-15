<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Functional;

use Contao\CoreBundle\Altcha\Altcha;
use Contao\TestCase\FunctionalTestCase;

class AltchaTest extends FunctionalTestCase
{
    public function testRejectsAnAlreadyConsumedChallenge(): void
    {
        self::bootKernel();
        self::resetDatabaseSchema();

        $container = self::getContainer();
        $entityManager = $container->get('doctrine')->getManager();

        /** @var Altcha $validator */
        $validator = $container->get('contao.altcha');
        $challenge = $validator->createChallenge(number: 42);

        $payload = base64_encode(json_encode($challenge->toArray() + ['number' => 42], JSON_THROW_ON_ERROR));

        $this->assertTrue($validator->validate($payload));
        $this->assertFalse($validator->validate($payload));
        $this->assertTrue($entityManager->isOpen());
    }
}
