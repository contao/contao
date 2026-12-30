<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\EventListener\DataContainer;

use Contao\BackendUser;
use Contao\CoreBundle\DataContainer\ElementTypes;
use Contao\CoreBundle\EventListener\DataContainer\ContentElementTypeListener;
use Contao\CoreBundle\EventListener\DataContainer\ElementTypePickerListener;
use Contao\CoreBundle\Tests\TestCase;
use Contao\DC_Table;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

class ElementTypePickerListenerTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['TL_DCA']);

        parent::tearDown();
    }

    #[DataProvider('getRequests')]
    public function testSetsTheSubmittedType(Request $request, string|null $expected): void
    {
        $this->getListener($request)->setSubmittedType($this->getDataContainer());

        $this->assertSame($expected, $GLOBALS['TL_DCA']['tl_content']['fields']['type']['default'] ?? null);
    }

    public static function getRequests(): iterable
    {
        yield 'allowed type' => [Request::create('/contao?act=create', 'POST', ['type' => 'image']), 'image'];
        yield 'type that is not allowed' => [Request::create('/contao?act=create', 'POST', ['type' => 'html']), null];
        yield 'no type' => [Request::create('/contao?act=create', 'POST'), null];
        yield 'other action' => [Request::create('/contao?act=edit', 'POST', ['type' => 'image']), null];
        yield 'GET request' => [Request::create('/contao?act=create&type=image'), null];
    }

    public function testEnablesThePicker(): void
    {
        $user = $this->createClassWithPropertiesStub(BackendUser::class, ['id' => 7, 'doNotUseTypePicker' => null]);

        $this->getListener(user: $user)->enablePicker($this->getDataContainer());

        $dca = $GLOBALS['TL_DCA']['tl_content'];

        $this->assertSame('contao--element-types-7', $dca['list']['sorting']['typePicker']['storage_key']);
        $this->assertCount(1, $dca['fields']['type']['wizard']);
        $this->assertTrue($dca['list']['operations']['new']['primary']);
    }

    public function testDoesNotEnableThePickerIfTheUserHasDisabledIt(): void
    {
        $user = $this->createClassWithPropertiesStub(BackendUser::class, ['id' => 7, 'doNotUseTypePicker' => true]);

        $this->getListener(user: $user)->enablePicker($this->getDataContainer());

        $this->assertArrayNotHasKey('TL_DCA', $GLOBALS);
    }

    public function testRespectsThePermissionToEditTheType(): void
    {
        $GLOBALS['TL_DCA']['tl_content']['fields']['type']['exclude'] = true;

        $user = $this->createClassWithPropertiesStub(BackendUser::class, ['id' => 7, 'doNotUseTypePicker' => null]);
        $request = Request::create('/contao?act=create', 'POST', ['type' => 'image']);

        $listener = $this->getListener($request, $user, false);
        $listener->setSubmittedType($this->getDataContainer());
        $listener->enablePicker($this->getDataContainer());

        $this->assertSame(['tl_content' => ['fields' => ['type' => ['exclude' => true]]]], $GLOBALS['TL_DCA']);
    }

    public function testKeepsTheSelectMenuWhenOverridingMultipleElements(): void
    {
        $user = $this->createClassWithPropertiesStub(BackendUser::class, ['id' => 7, 'doNotUseTypePicker' => null]);

        $this->getListener(Request::create('/contao?act=overrideAll'), $user)->enablePicker($this->getDataContainer());

        $this->assertArrayNotHasKey('fields', $GLOBALS['TL_DCA']['tl_content']);
    }

    private function getDataContainer(): DC_Table
    {
        return $this->createClassWithPropertiesStub(DC_Table::class, ['parentTable' => 'tl_article', 'currentPid' => 42]);
    }

    private function getListener(Request|null $request = null, BackendUser|null $user = null, bool $canEditType = true): ElementTypePickerListener
    {
        $contentElementTypeListener = $this->createStub(ContentElementTypeListener::class);
        $contentElementTypeListener
            ->method('getAllowedElements')
            ->willReturn(['texts' => ['text'], 'media' => ['image']])
        ;

        $security = $this->createStub(Security::class);
        $security
            ->method('getUser')
            ->willReturn($user)
        ;
        $security
            ->method('isGranted')
            ->willReturn($canEditType)
        ;

        return new ElementTypePickerListener(
            $contentElementTypeListener,
            $this->createStub(ElementTypes::class),
            $security,
            new RequestStack($request ? [$request] : []),
            $this->createStub(UrlGeneratorInterface::class),
            $this->createStub(Environment::class),
        );
    }
}
