<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Altcha;

use Contao\CoreBundle\Altcha\Config\Algorithm;
use Contao\CoreBundle\Altcha\Exception\InvalidAlgorithmException;
use Contao\CoreBundle\Repository\AltchaRepository;

/**
 * @internal
 */
class Altcha
{
    public function __construct(
        private readonly AltchaRepository $repository,
        private readonly string $secret,
        private readonly string $altchaAlgorithm,
        private readonly int $altchaRangeMax,
        private readonly int $altchaChallengeExpiry,
    ) {
    }

    public function getRangeMax(): int
    {
        return $this->altchaRangeMax;
    }

    /**
     * @throws InvalidAlgorithmException
     */
    public function createChallenge(string|null $salt = null, int|null $number = null): AltchaChallenge
    {
        $algorithms = Algorithm::values();

        if (!\in_array($this->altchaAlgorithm, $algorithms, true)) {
            throw new InvalidAlgorithmException(\sprintf('Invalid algorithm selected. It has to be one of these: %s', implode(', ', $algorithms)));
        }

        if (!$salt) {
            $salt = bin2hex(random_bytes(12)).'?expires='.strtotime("now +$this->altchaChallengeExpiry seconds").'&';
        }

        $number ??= random_int(0, $this->altchaRangeMax);

        $algorithm = str_replace('-', '', strtolower($this->altchaAlgorithm));
        $challenge = hash($algorithm, $salt.$number);
        $signature = hash_hmac($algorithm, $challenge, $this->secret);

        return new AltchaChallenge($this->altchaAlgorithm, $challenge, $salt, $signature);
    }

    /**
     * @throws \InvalidArgumentException if the payload is structurally invalid
     */
    public function validate(string $payload): bool
    {
        $decoded = base64_decode($payload, true);

        if (false === $decoded) {
            throw new \InvalidArgumentException('Invalid payload given.');
        }

        try {
            $json = json_decode($decoded, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \InvalidArgumentException('Invalid payload given.', previous: $e);
        }

        if (!\is_array($json)) {
            throw new \InvalidArgumentException('Invalid payload given.');
        }

        foreach (['challenge', 'salt', 'algorithm', 'signature'] as $key) {
            if (!isset($json[$key]) || !\is_string($json[$key])) {
                throw new \InvalidArgumentException('Invalid payload given.');
            }
        }

        if (!isset($json['number']) || !\is_int($json['number'])) {
            throw new \InvalidArgumentException('Invalid payload given.');
        }

        parse_str(explode('?', $json['salt'], 2)[1] ?? '', $parameters);

        $expiry = (int) ($parameters['expires'] ?? 0);

        if ($expiry < time()) {
            return false;
        }

        $check = $this->createChallenge($json['salt'], $json['number']);

        if ($json['algorithm'] !== $check->getAlgorithm()) {
            return false;
        }

        if ($json['challenge'] !== $check->getChallenge()) {
            return false;
        }

        if ($json['signature'] !== $check->getSignature()) {
            return false;
        }

        // The challenge may expire while the insert is waiting on the database.
        return $this->repository->consume($json['challenge'], new \DateTimeImmutable()->setTimestamp($expiry))
            && $expiry >= time();
    }
}
