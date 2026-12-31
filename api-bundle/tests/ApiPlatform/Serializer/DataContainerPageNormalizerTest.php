<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\ApiBundle\Tests\ApiPlatform\Serializer;

use Contao\ApiBundle\ApiPlatform\Serializer\DataContainerPageNormalizer;
use Contao\ApiBundle\DataContainer\DataContainerPage;
use Contao\ApiBundle\DataContainer\PartialDataContainerPage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class DataContainerPageNormalizerTest extends TestCase
{
    #[DataProvider('providePages')]
    public function testAddsTheTruncationOfACollectionWithAKnownTotal(object $page, array $context, array $expected): void
    {
        $decorated = $this->createStub(NormalizerInterface::class);
        $decorated
            ->method('normalize')
            ->willReturn(['totalItems' => 2])
        ;

        $this->assertSame($expected, new DataContainerPageNormalizer($decorated)->normalize($page, 'jsonld', $context));
    }

    public static function providePages(): iterable
    {
        yield 'complete' => [new DataContainerPage([], 1, 30, 2), [], ['totalItems' => 2, 'truncated' => false]];
        yield 'truncated' => [new DataContainerPage([], 1, 30, 2, true), [], ['totalItems' => 2, 'truncated' => true]];
        yield 'nested collection' => [new DataContainerPage([], 1, 30, 2, true), ['api_sub_level' => true], ['totalItems' => 2]];
        yield 'unknown total' => [new PartialDataContainerPage([], 1), [], ['totalItems' => 2]];
    }
}
