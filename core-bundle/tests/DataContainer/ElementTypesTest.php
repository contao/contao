<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\DataContainer;

use Contao\CoreBundle\DataContainer\ElementTypes;
use Contao\CoreBundle\EventListener\DataContainer\ContentElementTypeListener;
use Contao\CoreBundle\Tests\TestCase;

class ElementTypesTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['TL_DCA']);

        parent::tearDown();
    }

    public function testReturnsTheAllowedTypes(): void
    {
        $listener = $this->createMock(ContentElementTypeListener::class);
        $listener
            ->expects($this->once())
            ->method('getAllowedElements')
            ->with('tl_article', 42)
            ->willReturn(['texts' => ['text'], 'other' => ['foo']])
        ;

        $this->assertSame(
            [
                'texts' => [
                    ['type' => 'text', 'icon' => 'content_element_text.svg', 'preview' => null],
                ],
                'other' => [
                    ['type' => 'foo', 'icon' => 'content_element_default.svg', 'preview' => null],
                ],
            ],
            $this->getElementTypes($listener)->getAllowed('tl_article', 42),
        );
    }

    public function testUsesTheIconsOfTheDataContainer(): void
    {
        $elementTypes = $this->getElementTypes();

        $GLOBALS['TL_DCA']['tl_content']['fields']['type']['eval'] = [
            'icons' => ['text' => 'dca.svg'],
            'previews' => ['text' => 'dca.png'],
        ];

        $this->assertSame('dca.svg', $elementTypes->get('text')['icon']);
        $this->assertSame('dca.png', $elementTypes->get('text')['preview']);
    }

    private function getElementTypes(ContentElementTypeListener|null $listener = null): ElementTypes
    {
        return new ElementTypes(
            $listener ?? $this->createStub(ContentElementTypeListener::class),
            ['content_element_text.svg' => 'icons/content_element_text.svg'],
        );
    }
}
