<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\ApiBundle\ApiPlatform\Serializer;

use Contao\ApiBundle\DataContainer\DataContainerPage;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Tells the client whether a collection with a known total contains all records.
 */
final class DataContainerPageNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    public function __construct(private readonly NormalizerInterface $decorated)
    {
    }

    public function normalize(mixed $data, string|null $format = null, array $context = []): \ArrayObject|array|bool|float|int|string|null
    {
        $normalized = $this->decorated->normalize($data, $format, $context);

        if ($data instanceof DataContainerPage && \is_array($normalized) && !isset($context['api_sub_level'])) {
            $normalized['truncated'] = $data->isTruncated();
        }

        return $normalized;
    }

    public function supportsNormalization(mixed $data, string|null $format = null, array $context = []): bool
    {
        return $this->decorated->supportsNormalization($data, $format, $context);
    }

    public function getSupportedTypes(string|null $format): array
    {
        return $this->decorated->getSupportedTypes($format);
    }

    public function setNormalizer(NormalizerInterface $normalizer): void
    {
        if ($this->decorated instanceof NormalizerAwareInterface) {
            $this->decorated->setNormalizer($normalizer);
        }
    }
}
