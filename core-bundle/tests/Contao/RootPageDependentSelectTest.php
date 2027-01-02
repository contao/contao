<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Contao;

use Contao\Config;
use Contao\CoreBundle\String\HtmlAttributes;
use Contao\CoreBundle\Tests\TestCase;
use Contao\Model\Collection;
use Contao\PageModel;
use Contao\RootPageDependentSelect;
use Contao\System;
use PHPUnit\Framework\MockObject\Stub;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\Runtime\EscaperRuntime;
use Twig\TwigFunction;

class RootPageDependentSelectTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['TL_MIME']);

        $this->resetStaticProperties([System::class, Config::class]);

        parent::tearDown();
    }

    public function testRendersMultipleSelects(): void
    {
        $rootPages = [
            $this->mockPageModel(['id' => 1, 'title' => 'Root Page 1', 'language' => 'en']),
            $this->mockPageModel(['id' => 2, 'title' => 'Root Page 2', 'language' => 'de']),
            $this->mockPageModel(['id' => 3, 'title' => 'Root Page 3', 'language' => 'fr']),
        ];

        $pageAdapter = $this->createAdapterMock(['findByType']);
        $pageAdapter
            ->expects($this->once())
            ->method('findByType')
            ->with('root', ['order' => 'sorting'])
            ->willReturn(new Collection($rootPages, 'tl_page'))
        ;

        $translator = $this->createMock(TranslatorInterface::class);
        $translator
            ->expects($this->once())
            ->method('trans')
            ->with('tl_module.rootPageDependentModulesBlankOptionLabel', [], 'contao_tl_module')
            ->willReturn('Choose module for "%s"')
        ;

        $requestStack = new RequestStack([new Request()]);

        $container = $this->getContainerWithContaoConfiguration();
        $container->set('contao.framework', $this->createContaoFrameworkStub([PageModel::class => $pageAdapter]));
        $container->set('translator', $translator);
        $container->set('request_stack', $requestStack);
        $container->set('twig', $this->getTwigEnvironment());

        System::setContainer($container);

        $fieldConfig = [
            'name' => 'rootPageDependentModules',
            'options' => [
                '10' => 'Module-10',
                '20' => 'Module-20',
                '30' => 'Module-30',
            ],
            'eval' => [
                'includeBlankOption' => true,
            ],
        ];

        $widget = new RootPageDependentSelect(RootPageDependentSelect::getAttributesFromDca($fieldConfig, $fieldConfig['name']));

        $expectedOutput = <<<'OUTPUT'
            <div class="tl_select_wrapper" data-controller="contao--choices">
                <select
                    name="rootPageDependentModules[1]"
                    id="ctrl_rootPageDependentModules-1"
                    class="tl_select"
                    data-action="focus-&gt;contao--scroll-offset#store">
                    <option value>Choose module for &#34;Root Page 1&#34;</option>
                    <option value="10">Module-10</option>
                    <option value="20">Module-20</option>
                    <option value="30">Module-30</option>
                </select>
            </div>
            <div class="tl_select_wrapper" data-controller="contao--choices">
                <select
                    name="rootPageDependentModules[2]"
                    id="ctrl_rootPageDependentModules-2"
                    class="tl_select"
                    data-action="focus-&gt;contao--scroll-offset#store">
                    <option value>Choose module for &#34;Root Page 2&#34;</option>
                    <option value="10">Module-10</option>
                    <option value="20">Module-20</option>
                    <option value="30">Module-30</option>
                </select>
            </div>
            <div class="tl_select_wrapper" data-controller="contao--choices">
                <select
                    name="rootPageDependentModules[3]"
                    id="ctrl_rootPageDependentModules-3"
                    class="tl_select"
                    data-action="focus-&gt;contao--scroll-offset#store">
                    <option value>Choose module for &#34;Root Page 3&#34;</option>
                    <option value="10">Module-10</option>
                    <option value="20">Module-20</option>
                    <option value="30">Module-30</option>
                </select>
            </div>
            OUTPUT;

        $this->assertSame($this->normalizeHtml($expectedOutput), $this->normalizeHtml($widget->generate()));
    }

    public function testRendersMultipleSelectsWithContentElements(): void
    {
        $rootPages = [
            $this->mockPageModel(['id' => 1, 'title' => 'Root Page 1', 'language' => 'en']),
            $this->mockPageModel(['id' => 2, 'title' => 'Root Page 2', 'language' => 'de']),
            $this->mockPageModel(['id' => 3, 'title' => 'Root Page 3', 'language' => 'fr']),
        ];

        $pageAdapter = $this->createAdapterMock(['findByType']);
        $pageAdapter
            ->expects($this->once())
            ->method('findByType')
            ->with('root', ['order' => 'sorting'])
            ->willReturn(new Collection($rootPages, 'tl_page'))
        ;

        $translator = $this->createMock(TranslatorInterface::class);
        $translator
            ->expects($this->once())
            ->method('trans')
            ->with('tl_module.rootPageDependentModulesBlankOptionLabel', [], 'contao_tl_module')
            ->willReturn('Choose module for "%s"')
        ;

        $requestStack = new RequestStack([new Request()]);

        $container = $this->getContainerWithContaoConfiguration();
        $container->set('contao.framework', $this->createContaoFrameworkStub([PageModel::class => $pageAdapter]));
        $container->set('translator', $translator);
        $container->set('request_stack', $requestStack);
        $container->set('twig', $this->getTwigEnvironment());

        System::setContainer($container);

        $fieldConfig = [
            'name' => 'rootPageDependentModules',
            'options' => [
                'MSC.mw_elements' => [
                    'content-10' => 'Element-10',
                    'content-20' => 'Element-20',
                    'content-30' => 'Element-30',
                ],
                'MSC.mw_modules' => [
                    '10' => 'Module-10',
                    '20' => 'Module-20',
                    '30' => 'Module-30',
                ],
            ],
            'eval' => [
                'includeBlankOption' => true,
            ],
        ];

        $widget = new RootPageDependentSelect(RootPageDependentSelect::getAttributesFromDca($fieldConfig, $fieldConfig['name']));

        $expectedOutput = <<<'OUTPUT'
            <div class="tl_select_wrapper" data-controller="contao--choices">
                <select
                    name="rootPageDependentModules[1]"
                    id="ctrl_rootPageDependentModules-1"
                    class="tl_select"
                    data-action="focus-&gt;contao--scroll-offset#store">
                    <option value>Choose module for &#34;Root Page 1&#34;</option>
                    <optgroup label="MSC.mw_elements">
                        <option value="content-10">Element-10</option>
                        <option value="content-20">Element-20</option>
                        <option value="content-30">Element-30</option>
                    </optgroup>
                    <optgroup label="MSC.mw_modules">
                        <option value="10">Module-10</option>
                        <option value="20">Module-20</option>
                        <option value="30">Module-30</option>
                    </optgroup>
                </select>
            </div>
            <div class="tl_select_wrapper" data-controller="contao--choices">
                <select
                    name="rootPageDependentModules[2]"
                    id="ctrl_rootPageDependentModules-2"
                    class="tl_select"
                    data-action="focus-&gt;contao--scroll-offset#store">
                    <option value>Choose module for &#34;Root Page 2&#34;</option>
                    <optgroup label="MSC.mw_elements">
                        <option value="content-10">Element-10</option>
                        <option value="content-20">Element-20</option>
                        <option value="content-30">Element-30</option>
                    </optgroup>
                    <optgroup label="MSC.mw_modules">
                        <option value="10">Module-10</option>
                        <option value="20">Module-20</option>
                        <option value="30">Module-30</option>
                    </optgroup>
                </select>
            </div>
            <div class="tl_select_wrapper" data-controller="contao--choices">
                <select
                    name="rootPageDependentModules[3]"
                    id="ctrl_rootPageDependentModules-3"
                    class="tl_select"
                    data-action="focus-&gt;contao--scroll-offset#store">
                    <option value>Choose module for &#34;Root Page 3&#34;</option>
                    <optgroup label="MSC.mw_elements">
                        <option value="content-10">Element-10</option>
                        <option value="content-20">Element-20</option>
                        <option value="content-30">Element-30</option>
                    </optgroup>
                    <optgroup label="MSC.mw_modules">
                        <option value="10">Module-10</option>
                        <option value="20">Module-20</option>
                        <option value="30">Module-30</option>
                    </optgroup>
                </select>
            </div>
            OUTPUT;

        $this->assertSame($this->normalizeHtml($expectedOutput), $this->normalizeHtml($widget->generate()));
    }

    private function normalizeHtml(string $html): string
    {
        return trim(preg_replace(['/\s+/', '/\s*(<|>)\s*/'], [' ', '$1'], $html));
    }

    private function getTwigEnvironment(): Environment
    {
        $loader = new FilesystemLoader();
        $loader->addPath(__DIR__.'/../../contao/templates', 'Contao');

        $environment = new Environment($loader);
        $environment->addFunction(new TwigFunction('attrs', static fn (HtmlAttributes|string|null $attributes = null): HtmlAttributes => new HtmlAttributes($attributes), ['is_safe' => ['html']]));
        $environment->getRuntime(EscaperRuntime::class)->addSafeClass(HtmlAttributes::class, ['html']);

        return $environment;
    }

    private function mockPageModel(array $properties): PageModel&Stub
    {
        $model = $this->createClassWithPropertiesStub(PageModel::class);

        foreach ($properties as $key => $property) {
            $model->$key = $property;
        }

        return $model;
    }
}
