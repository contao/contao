<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Search\Backend;

use Contao\CoreBundle\Image\Studio\FigureBuilder;
use Contao\CoreBundle\Search\Backend\Document;
use Contao\CoreBundle\Search\Backend\Hit;
use PHPUnit\Framework\TestCase;

class HitTest extends TestCase
{
    public function testHit(): void
    {
        $figureBuilder = $this->createStub(FigureBuilder::class);

        $hit = new Hit(new Document('42', 'type', 'searchable'), 'title', 'https://example.com')
            ->withContext('context')
            ->withImageFigureBuilder($figureBuilder)
            ->withEditUrl('https://example.com?edit=true')
            ->withBreadcrumbs([['label' => 'Website']])
            ->withMetadata(['foo' => 'bar'])
            ->withPublicData(['baz' => 'qux'])
        ;

        $this->assertSame('title', $hit->getTitle());
        $this->assertSame('https://example.com', $hit->getViewUrl());
        $this->assertSame('context', $hit->getContext());
        $this->assertSame($figureBuilder, $hit->getImageFigureBuilder());
        $this->assertSame('https://example.com?edit=true', $hit->getEditUrl());
        $this->assertSame(['foo' => 'bar'], $hit->getMetadata());
        $this->assertSame(['baz' => 'qux'], $hit->getPublicData());
        $this->assertSame('type', $hit->getVisibleType());

        $publicArray = [
            'id' => '42',
            'type' => 'type',
            'visibleType' => 'type',
            'title' => 'title',
            'viewUrl' => 'https://example.com',
            'editUrl' => 'https://example.com?edit=true',
            'breadcrumbs' => [['label' => 'Website']],
            'context' => 'context',
            'publicData' => ['baz' => 'qux'],
        ];

        $this->assertSame($publicArray, $hit->toPublicArray());
        $this->assertSame([...$publicArray, 'metadata' => ['foo' => 'bar']], $hit->toArray());

        $hit = $hit->withVisibleType('visible-type');
        $this->assertSame('visible-type', $hit->getVisibleType());
    }

    public function testTitleAndViewUrlCanBeReplacedWithoutChangingTheOriginalHit(): void
    {
        $document = new Document('42', 'type', 'searchable');

        $hit = new Hit($document, 'title', 'https://example.com');

        $updatedHit = $hit
            ->withTitle('new title')
            ->withViewUrl('https://example.com/new')
        ;

        $this->assertSame($document, $hit->getDocument());
        $this->assertSame('title', $hit->getTitle());
        $this->assertSame('https://example.com', $hit->getViewUrl());
        $this->assertSame($document, $updatedHit->getDocument());
        $this->assertSame('new title', $updatedHit->getTitle());
        $this->assertSame('https://example.com/new', $updatedHit->getViewUrl());
    }
}
