<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Twig\Runtime;

use Contao\ContentModel;
use Contao\Controller;
use Contao\CoreBundle\Fragment\Reference\ContentElementReference;
use Contao\CoreBundle\Fragment\Reference\FrontendModuleReference;
use Contao\CoreBundle\Tests\TestCase;
use Contao\CoreBundle\Twig\Runtime\FragmentRuntime;
use Contao\ModuleModel;

class FragmentRuntimeTest extends TestCase
{
    public function testRenderModuleFromType(): void
    {
        $controllerAdapter = $this->createAdapterMock(['getFrontendModule']);
        $controllerAdapter
            ->expects($this->once())
            ->method('getFrontendModule')
            ->with($this->callback(
                function (ModuleModel $model) {
                    $this->assertSame(['type' => 'navigation', 'foo' => 'bar'], array_intersect_key($model->row(), ['type' => null, 'foo' => null]));

                    return true;
                },
            ))
            ->willReturn('runtime-result')
        ;

        $framework = $this->createContaoFrameworkStub(
            [Controller::class => $controllerAdapter],
            [ModuleModel::class => $this->createClassWithPropertiesStub(ModuleModel::class)],
        );

        $runtime = new FragmentRuntime($framework);
        $result = $runtime->renderModule([], 'navigation', ['foo' => 'bar']);

        $this->assertSame('runtime-result', $result);
    }

    public function testRenderModuleFromId(): void
    {
        $controllerAdapter = $this->createAdapterMock(['getFrontendModule']);
        $controllerAdapter
            ->expects($this->once())
            ->method('getFrontendModule')
            ->with($this->callback(
                function (ModuleModel $model) {
                    $this->assertSame(['id' => 42, 'type' => 'navigation', 'foo' => 'bar'], $model->row());

                    return true;
                },
            ))
            ->willReturn('runtime-result')
        ;

        $moduleAdapter = $this->createAdapterMock(['findById']);
        $moduleAdapter
            ->expects($this->once())
            ->method('findById')
            ->with(42)
            ->willReturn($this->createClassWithPropertiesStub(ModuleModel::class, ['id' => 42, 'type' => 'navigation']))
        ;

        $framework = $this->createContaoFrameworkStub([
            Controller::class => $controllerAdapter,
            ModuleModel::class => $moduleAdapter,
        ]);

        $runtime = new FragmentRuntime($framework);
        $result = $runtime->renderModule([], 42, ['foo' => 'bar']);

        $this->assertSame('runtime-result', $result);
    }

    public function testRenderArticleModule(): void
    {
        $controllerAdapter = $this->createAdapterMock(['getFrontendModule']);
        $controllerAdapter
            ->expects($this->once())
            ->method('getFrontendModule')
            ->with(0, 'foo')
            ->willReturn('runtime-result')
        ;

        $framework = $this->createContaoFrameworkStub(
            [Controller::class => $controllerAdapter],
            [ModuleModel::class => $this->createClassWithPropertiesStub(ModuleModel::class)],
        );

        $runtime = new FragmentRuntime($framework);
        $result = $runtime->renderModule(['_slot_name' => 'foo'], 'article');

        $this->assertSame('runtime-result', $result);
    }

    public function testRenderPreloadedModule(): void
    {
        $controllerAdapter = $this->createAdapterMock(['getFrontendModule']);
        $controllerAdapter
            ->expects($this->never())
            ->method('getFrontendModule')
        ;

        $runtime = new FragmentRuntime($this->createContaoFrameworkStub([Controller::class => $controllerAdapter]));
        $result = $runtime->renderModule(['_slot_name' => 'main', '_preloaded_modules' => [42 => 'preloaded-result']], 42);

        $this->assertSame('preloaded-result', $result);
    }

    public function testRenderArticleModuleWithPreloadedContentElements(): void
    {
        $controllerAdapter = $this->createAdapterMock(['getFrontendModule']);
        $controllerAdapter
            ->expects($this->once())
            ->method('getFrontendModule')
            ->with(0, 'main', [11 => 'preloaded-element'])
            ->willReturn('runtime-result')
        ;

        $runtime = new FragmentRuntime($this->createContaoFrameworkStub([Controller::class => $controllerAdapter]));
        $result = $runtime->renderModule(['_slot_name' => 'main', '_preloaded_content_elements' => [11 => 'preloaded-element']], 'article');

        $this->assertSame('runtime-result', $result);
    }

    public function testRenderModuleFromUnavailableId(): void
    {
        $controllerAdapter = $this->createAdapterMock(['getFrontendModule']);
        $controllerAdapter
            ->expects($this->once())
            ->method('getFrontendModule')
            ->with(null)
            ->willReturn('')
        ;

        $moduleAdapter = $this->createAdapterMock(['findById']);
        $moduleAdapter
            ->expects($this->once())
            ->method('findById')
            ->with(42)
            ->willReturn(null)
        ;

        $framework = $this->createContaoFrameworkStub([
            Controller::class => $controllerAdapter,
            ModuleModel::class => $moduleAdapter,
        ]);

        $runtime = new FragmentRuntime($framework);
        $result = $runtime->renderModule([], 42, ['foo' => 'bar']);

        $this->assertSame('', $result);
    }

    public function testRenderContentFromType(): void
    {
        $controllerAdapter = $this->createAdapterMock(['getContentElement']);
        $controllerAdapter
            ->expects($this->once())
            ->method('getContentElement')
            ->with($this->callback(
                function (ContentModel $model) {
                    $this->assertSame(['type' => 'text', 'foo' => 'bar', 'headline' => serialize(['unit' => 'h2', 'value' => 'Test'])], array_intersect_key($model->row(), ['type' => null, 'foo' => null, 'headline' => null]));

                    return true;
                },
            ))
            ->willReturn('runtime-result')
        ;

        $framework = $this->createContaoFrameworkStub(
            [Controller::class => $controllerAdapter],
            [ContentModel::class => $this->createClassWithPropertiesStub(ContentModel::class)],
        );

        $runtime = new FragmentRuntime($framework);
        $result = $runtime->renderContent('text', ['foo' => 'bar', 'headline' => ['unit' => 'h2', 'value' => 'Test']]);

        $this->assertSame('runtime-result', $result);
    }

    public function testRenderNestedContent(): void
    {
        $controllerAdapter = $this->createAdapterMock(['getContentElement']);
        $controllerAdapter
            ->expects($this->once())
            ->method('getContentElement')
            ->with($this->callback(
                function (ContentElementReference $reference) {
                    $this->assertSame(
                        ['type' => 'slider', 'headline' => serialize(['unit' => 'h2', 'value' => 'Test'])],
                        array_intersect_key($reference->getContentModel()->row(), ['type' => null, 'headline' => null]),
                    );
                    $this->assertSame(
                        ['type' => 'text', 'text' => '<p>Test</p>'],
                        array_intersect_key($reference->attributes['nestedFragments'][0]->getContentModel()->row(), ['type' => null, 'text' => null]),
                    );

                    return true;
                },
            ))
            ->willReturn('runtime-result')
        ;

        $framework = $this->createContaoFrameworkStub(
            [Controller::class => $controllerAdapter],
            [ContentModel::class => fn () => $this->createClassWithPropertiesStub(ContentModel::class)],
        );

        $runtime = new FragmentRuntime($framework);

        $result = $runtime->renderContent('slider', [
            'headline' => [
                'unit' => 'h2',
                'value' => 'Test',
            ],
            'nested_fragments' => [
                [
                    'type' => 'text',
                    'text' => '<p>Test</p>',
                ],
            ],
        ]);

        $this->assertSame('runtime-result', $result);
    }

    public function testRenderContentFromId(): void
    {
        $controllerAdapter = $this->createAdapterMock(['getContentElement']);
        $controllerAdapter
            ->expects($this->once())
            ->method('getContentElement')
            ->with($this->callback(
                function (ContentModel $model) {
                    $this->assertSame(['id' => 42, 'type' => 'text', 'foo' => 'bar'], $model->row());

                    return true;
                },
            ))
            ->willReturn('runtime-result')
        ;

        $contentAdapter = $this->createAdapterMock(['findById']);
        $contentAdapter
            ->expects($this->once())
            ->method('findById')
            ->with(42)
            ->willReturn($this->createClassWithPropertiesStub(ContentModel::class, ['id' => 42, 'type' => 'text']))
        ;

        $framework = $this->createContaoFrameworkStub([
            Controller::class => $controllerAdapter,
            ContentModel::class => $contentAdapter,
        ]);

        $runtime = new FragmentRuntime($framework);
        $result = $runtime->renderContent(42, ['foo' => 'bar']);

        $this->assertSame('runtime-result', $result);
    }

    public function testRenderContentFromUnavailableId(): void
    {
        $controllerAdapter = $this->createAdapterMock(['getContentElement']);
        $controllerAdapter
            ->expects($this->once())
            ->method('getContentElement')
            ->with(null)
            ->willReturn('')
        ;

        $contentAdapter = $this->createAdapterMock(['findById']);
        $contentAdapter
            ->expects($this->once())
            ->method('findById')
            ->with(42)
            ->willReturn(null)
        ;

        $framework = $this->createContaoFrameworkStub([
            Controller::class => $controllerAdapter,
            ContentModel::class => $contentAdapter,
        ]);

        $runtime = new FragmentRuntime($framework);
        $result = $runtime->renderContent(42, ['foo' => 'bar']);

        $this->assertSame('', $result);
    }

    public function testRenderModuleFromReference(): void
    {
        $model = $this->createClassWithPropertiesStub(ModuleModel::class, ['id' => 42, 'type' => 'navigation']);
        $reference = new FrontendModuleReference($model, 'header', ['cssID' => ' id="example"'], true);

        $controllerAdapter = $this->createAdapterMock(['getFrontendModule']);
        $controllerAdapter
            ->expects($this->once())
            ->method('getFrontendModule')
            ->with($this->identicalTo($reference))
            ->willReturn('runtime-result')
        ;

        $runtime = new FragmentRuntime($this->createContaoFrameworkStub([Controller::class => $controllerAdapter]));

        $this->assertSame('runtime-result', $runtime->renderModule(['_slot_name' => 'footer'], $reference));
    }
}
