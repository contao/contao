<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Altcha;

use Contao\CoreBundle\Altcha\Altcha;
use Contao\CoreBundle\Altcha\Exception\InvalidAlgorithmException;
use Contao\CoreBundle\Repository\AltchaRepository;
use Contao\CoreBundle\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class AltchaTest extends TestCase
{
    public function testCreatesTheChallenge(): void
    {
        $challenge = $this->getAltcha()->createChallenge();

        $this->assertSame(
            [
                'algorithm' => $challenge->getAlgorithm(),
                'challenge' => $challenge->getChallenge(),
                'salt' => $challenge->getSalt(),
                'signature' => $challenge->getSignature(),
            ],
            $challenge->toArray(),
        );
    }

    public function testFailsToCreateTheChallengeIfTheAlgorithmIsInvalid(): void
    {
        $altcha = $this->getAltcha(algorithm: 'SHA-128');

        $this->expectException(InvalidAlgorithmException::class);

        $altcha->createChallenge();
    }

    public function testValidatesThePayload(): void
    {
        $expiry = time() + 600;
        $repository = $this->createMock(AltchaRepository::class);

        $altcha = $this->getAltcha($repository);
        $challenge = $altcha->createChallenge('salt?expires='.$expiry, 42);

        $repository
            ->expects($this->once())
            ->method('consume')
            ->with($challenge->getChallenge(), new \DateTimeImmutable()->setTimestamp($expiry))
            ->willReturn(true)
        ;

        $payload = $challenge->toArray();
        $payload['number'] = 42;

        $this->assertTrue($altcha->validate(base64_encode(json_encode($payload, JSON_THROW_ON_ERROR))));
    }

    public function testDoesNotValidateThePayloadIfItIsInvalid(): void
    {
        $repository = $this->createMock(AltchaRepository::class);
        $repository
            ->expects($this->never())
            ->method('consume')
        ;

        $altcha = $this->getAltcha($repository);
        $challenge = $altcha->createChallenge('salt?expires='.(time() + 600), 42);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid payload given.');

        $altcha->validate(base64_encode(json_encode($challenge->toArray(), JSON_THROW_ON_ERROR)));
    }

    #[DataProvider('provideMalformedPayloads')]
    public function testRejectsMalformedPayloads(string $payload): void
    {
        $repository = $this->createMock(AltchaRepository::class);
        $repository
            ->expects($this->never())
            ->method('consume')
        ;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid payload given.');

        $this->getAltcha($repository)->validate($payload);
    }

    public static function provideMalformedPayloads(): iterable
    {
        $valid = [
            'algorithm' => 'SHA-256',
            'challenge' => 'challenge',
            'salt' => 'salt?expires='.(time() + 600),
            'signature' => 'signature',
            'number' => 42,
        ];

        yield 'not base64' => ['!!!not-base64!!!'];
        yield 'base64 of non-JSON' => [base64_encode('not json')];
        yield 'JSON scalar' => [base64_encode(json_encode('payload', JSON_THROW_ON_ERROR))];
        yield 'missing keys' => [base64_encode(json_encode(['challenge' => 'x'], JSON_THROW_ON_ERROR))];
        yield 'salt is not a string' => [base64_encode(json_encode([...$valid, 'salt' => ['x']], JSON_THROW_ON_ERROR))];
        yield 'number is not an integer' => [base64_encode(json_encode([...$valid, 'number' => '42'], JSON_THROW_ON_ERROR))];
    }

    public function testDoesNotValidateThePayloadIfTheChallengeWasAlreadyConsumed(): void
    {
        $repository = $this->createMock(AltchaRepository::class);
        $repository
            ->expects($this->once())
            ->method('consume')
            ->willReturn(false)
        ;

        $altcha = $this->getAltcha($repository);
        $challenge = $altcha->createChallenge('salt?expires='.(time() + 600), 42);

        $payload = $challenge->toArray();
        $payload['number'] = 42;

        $this->assertFalse($altcha->validate(base64_encode(json_encode($payload, JSON_THROW_ON_ERROR))));
    }

    public function testDoesNotValidateThePayloadIfTheChallengeHasExpired(): void
    {
        $repository = $this->createMock(AltchaRepository::class);
        $repository
            ->expects($this->never())
            ->method('consume')
        ;

        $altcha = $this->getAltcha($repository);
        $challenge = $altcha->createChallenge('salt?expires='.(time() - 600), 42);

        $payload = $challenge->toArray();
        $payload['number'] = 42;

        $this->assertFalse($altcha->validate(base64_encode(json_encode($payload, JSON_THROW_ON_ERROR))));
    }

    public function testDoesNotValidateThePayloadIfTheAlgorithmDoesNotMatch(): void
    {
        $repository = $this->createMock(AltchaRepository::class);
        $repository
            ->expects($this->never())
            ->method('consume')
        ;

        $altcha = $this->getAltcha($repository);
        $challenge = $altcha->createChallenge('salt?expires='.(time() + 600), 42);

        $payload = $challenge->toArray();
        $payload['number'] = 42;
        $payload['algorithm'] = 'SHA-128';

        $this->assertFalse($altcha->validate(base64_encode(json_encode($payload, JSON_THROW_ON_ERROR))));
    }

    public function testDoesNotValidateThePayloadIfTheChallengeDoesNotMatch(): void
    {
        $repository = $this->createMock(AltchaRepository::class);
        $repository
            ->expects($this->never())
            ->method('consume')
        ;

        $altcha = $this->getAltcha($repository);
        $challenge = $altcha->createChallenge('salt?expires='.(time() + 600), 42);

        $payload = $challenge->toArray();
        $payload['number'] = 42;
        $payload['challenge'] = 'foobar';

        $this->assertFalse($altcha->validate(base64_encode(json_encode($payload, JSON_THROW_ON_ERROR))));
    }

    public function testDoesNotValidateThePayloadIfTheSignatureDoesNotMatch(): void
    {
        $repository = $this->createMock(AltchaRepository::class);
        $repository
            ->expects($this->never())
            ->method('consume')
        ;

        $altcha = $this->getAltcha($repository);
        $challenge = $altcha->createChallenge('salt?expires='.(time() + 600), 42);

        $payload = $challenge->toArray();
        $payload['number'] = 42;
        $payload['signature'] = 'foobar';

        $this->assertFalse($altcha->validate(base64_encode(json_encode($payload, JSON_THROW_ON_ERROR))));
    }

    private function getAltcha(AltchaRepository|null $repository = null, string|null $algorithm = 'SHA-256'): Altcha
    {
        $repository ??= $this->createStub(AltchaRepository::class);

        return new Altcha($repository, 'secret', $algorithm, 100_000, 3600);
    }
}
