<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\ContentComposition;

use Contao\ContentModel;
use Contao\Controller;
use Contao\CoreBundle\Asset\ContaoContext;
use Contao\CoreBundle\ContentComposition\ContentCompositionBuilder;
use Contao\CoreBundle\Event\LayoutEvent;
use Contao\CoreBundle\Exception\NoLayoutSpecifiedException;
use Contao\CoreBundle\Fragment\FragmentCompositor;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Image\PictureFactory;
use Contao\CoreBundle\Image\Preview\PreviewFactory;
use Contao\CoreBundle\Routing\ResponseContext\CoreResponseContextFactory;
use Contao\CoreBundle\Routing\ResponseContext\HtmlHeadBag\HtmlHeadBag;
use Contao\CoreBundle\Routing\ResponseContext\JsonLd\JsonLdManager;
use Contao\CoreBundle\Routing\ResponseContext\ResponseContext;
use Contao\CoreBundle\Routing\ResponseContext\ResponseContextAccessor;
use Contao\CoreBundle\Tests\TestCase;
use Contao\CoreBundle\Twig\Renderer\RendererInterface;
use Contao\Database\Result;
use Contao\LayoutModel;
use Contao\Model\Collection;
use Contao\Module;
use Contao\ModuleModel;
use Contao\ModuleNavigation;
use Contao\ModuleProxy;
use Contao\PageModel;
use Contao\System;
use Contao\ThemeModel;
use Psr\Log\LoggerInterface;
use Spatie\SchemaOrg\Graph;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\LocaleAwareInterface;

class ContentCompositionBuilderTest extends TestCase
{
    protected function tearDown(): void
    {
        unset(
            $GLOBALS['TL_ADMIN_EMAIL'],
            $GLOBALS['TL_ADMIN_NAME'],
            $GLOBALS['TL_LANGUAGE'],
            $GLOBALS['TL_HEAD'],
            $GLOBALS['TL_BODY'],
            $GLOBALS['TL_STYLE_SHEETS'],
            $GLOBALS['TL_CSS'],
            $GLOBALS['TL_JAVASCRIPT'],
            $GLOBALS['objPage'],
        );

        $this->resetStaticProperties([System::class]);

        ini_restore('intl.default_locale');

        parent::tearDown();
    }

    public function testInstantiatingFailsIfThereIsNoLayout(): void
    {
        $framework = $this->createContaoFrameworkStub([
            LayoutModel::class => $this->createAdapterStub(['findById']),
        ]);

        $page = $this->createClassWithPropertiesStub(PageModel::class, ['layout' => 123]);

        $logger = $this->createMock(LoggerInterface::class);
        $logger
            ->expects($this->once())
            ->method('error')
            ->with('Could not find layout ID "123"')
        ;

        $builder = $this->getContentCompositionBuilder($framework, $page, $logger);

        $this->expectException(NoLayoutSpecifiedException::class);
        $this->expectExceptionMessage('No layout specified');

        $builder->buildLayoutTemplate();
    }

    public function testInstantiatingFailsIfLayoutIsNotOfModernType(): void
    {
        $layoutAdapter = $this->createAdapterMock(['findById']);
        $layoutAdapter
            ->expects($this->once())
            ->method('findById')
            ->with(2)
            ->willReturn(
                $this->createClassWithPropertiesStub(LayoutModel::class, ['type' => 'default']),
            )
        ;

        $framework = $this->createContaoFrameworkStub([LayoutModel::class => $layoutAdapter]);
        $page = $this->createClassWithPropertiesStub(PageModel::class, ['layout' => 2]);
        $builder = $this->getContentCompositionBuilder($framework, $page);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Layout type "default" is not supported in the Contao\CoreBundle\ContentComposition\ContentCompositionBuilder.');

        $builder->buildLayoutTemplate();
    }

    public function testSetsUpFrameworkAndAddsDefaultDataToTemplate(): void
    {
        $page = $this->createClassWithPropertiesStub(PageModel::class, [
            'layout' => 1,
            'language' => 'de-DE',
            'adminEmail' => 'admin@contao.org',
        ]);

        $pictureFactory = $this->createMock(PictureFactory::class);
        $pictureFactory
            ->expects($this->once())
            ->method('setDefaultDensities')
            ->with('<densities>')
        ;

        $previewFactory = $this->createMock(PreviewFactory::class);
        $previewFactory
            ->expects($this->once())
            ->method('setDefaultDensities')
            ->with('<densities>')
        ;

        $request = $this->createMock(Request::class);
        $request
            ->expects($this->once())
            ->method('setLocale')
            ->with('de_DE')
        ;

        $requestStack = $this->createStub(RequestStack::class);
        $requestStack
            ->method('getCurrentRequest')
            ->willReturn($request)
        ;

        $translator = $this->createMock(LocaleAwareInterface::class);
        $translator
            ->expects($this->once())
            ->method('setLocale')
            ->with('de_DE')
        ;

        $builder = $this->getContentCompositionBuilder(
            page: $page,
            pictureFactory: $pictureFactory,
            previewFactory: $previewFactory,
            requestStack: $requestStack,
            translator: $translator,
        );

        $this->assertNull($GLOBALS['objPage'] ?? null, 'global $objPage is not set beforehand');

        $template = $builder->buildLayoutTemplate();

        $this->assertSame('admin@contao.org', $GLOBALS['TL_ADMIN_EMAIL']);
        $this->assertSame('de-DE', $GLOBALS['TL_LANGUAGE']);
        $this->assertSame(1, $page->layoutId);
        $this->assertSame('<template>', $page->template);
        $this->assertSame('<templates-dir>', $page->templateGroup);

        $expectedTemplateData = [
            'locale' => 'de-DE',
            'rtl' => false,
            'page' => [
                'layout' => 1,
                'language' => 'de-DE',
                'adminEmail' => 'admin@contao.org',
                'layoutId' => 1,
                'template' => '<template>',
                'templateGroup' => '<templates-dir>',
            ],
            'layout' => [
                'id' => 1,
                'pid' => 42,
                'defaultImageDensities' => '<densities>',
                'template' => '<template>',
                'type' => 'modern',
            ],
            'element_references' => [],
        ];

        $templateData = $template->getData();

        unset($templateData['response_context']);

        $this->assertSame($expectedTemplateData, $templateData);
        $this->assertSame($page, $GLOBALS['objPage'], 'global $objPage is set after building');
    }

    public function testAddsResponseContextDataToTemplate(): void
    {
        $responseContext = new ResponseContext();
        $responseContext->add($htmlHeadBag = new HtmlHeadBag());
        $responseContext->add($jsonLdManager = new JsonLdManager($responseContext));

        $responseContextAccessor = $this->createMock(ResponseContextAccessor::class);
        $responseContextAccessor
            ->expects($this->once())
            ->method('getResponseContext')
            ->willReturn($responseContext)
        ;

        $responseContextFactory = $this->createMock(CoreResponseContextFactory::class);
        $responseContextFactory
            ->expects($this->never())
            ->method('createContaoWebpageResponseContext')
        ;

        $jsonLdManager
            ->getGraphForSchema(JsonLdManager::SCHEMA_ORG)
            ->set($jsonLdManager->createSchemaOrgTypeFromArray(['@type' => 'ImageObject', 'name' => 'Name']), Graph::IDENTIFIER_DEFAULT)
        ;

        $GLOBALS['TL_HEAD'][] = '<meta content="additional-tag">';
        $GLOBALS['TL_BODY'][] = '<script>/* additional script */</script>';
        $GLOBALS['TL_STYLE_SHEETS'][] = '<link rel="stylesheet" href="additional_stylesheet.css">';
        $GLOBALS['TL_CSS'][] = 'additional_stylesheet_filename.css|123';
        $GLOBALS['TL_JAVASCRIPT'][] = 'additional_javascript_filename.js|123|async|defer';

        $parameters = $this
            ->getContentCompositionBuilder(
                responseContextAccessor: $responseContextAccessor,
                responseContextFactory: $responseContextFactory,
            )
            ->buildLayoutTemplate()
            ->getData()
        ;

        $expectedResponseContextData = [
            'head' => $htmlHeadBag,
            'end_of_head' => [
                '<link rel="stylesheet" href="https://static-url/additional_stylesheet_filename.css?v=202cb962">',
                '<script src="https://static-url/additional_javascript_filename.js?v=202cb962" async defer></script>',
                '<link rel="stylesheet" href="additional_stylesheet.css">',
                '<meta content="additional-tag">',
            ],
            'end_of_body' => [
                '<script>/* additional script */</script>',
            ],
            'json_ld_scripts' => <<<'EOF'
                <script type="application/ld+json">
                {
                    "@context": "https:\/\/schema.org",
                    "@graph": [
                        {
                            "@type": "ImageObject",
                            "name": "Name"
                        }
                    ]
                }
                </script>
                EOF,
        ];

        $this->assertArrayHasKey('response_context', $parameters);
        $this->assertSame($expectedResponseContextData, iterator_to_array($parameters['response_context']->all()));
    }

    public function testAddsCompositedContentToTemplate(): void
    {
        $layout = $this->createClassWithPropertiesStub(LayoutModel::class, [
            'id' => 1,
            'pid' => 42,
            'defaultImageDensities' => '<densities>',
            'template' => '<template>',
            'type' => 'modern',
            'modules' => serialize([
                ['enable' => true, 'mod' => '1', 'col' => 'A'],
                ['enable' => false, 'mod' => '2', 'col' => 'B'],
                ['enable' => true, 'mod' => 'content-3', 'col' => 'C'],
                ['enable' => false, 'mod' => 'content-4', 'col' => 'D'],
                ['enable' => true, 'mod' => 'content-5', 'col' => 'A'],
            ]),
        ]);

        $renderer = $this->createStub(RendererInterface::class);
        $renderer
            ->method('render')
            ->willReturnCallback(
                function (string $template, array $parameters): string {
                    $this->assertSame('@Contao/<slot-template>.html.twig', $template);

                    return implode(',', array_map(
                        static fn (array $reference): string => "<rendered {$reference['type']} {$reference['id']}>",
                        $parameters['references'],
                    ));
                },
            )
        ;

        $template = $this
            ->getContentCompositionBuilder($this->mockFramework($layout))
            ->setSlotTemplate('<slot-template>')
            ->setSlotRenderer($renderer)
            ->buildLayoutTemplate()
        ;

        $parameters = $template->getData();

        $this->assertSame(
            [
                'A' => [
                    ['type' => 'frontend_module', 'id' => 1],
                    ['type' => 'content_element', 'id' => 5],
                ],
                'C' => [
                    ['type' => 'content_element', 'id' => 3],
                ],
            ],
            $parameters['element_references'],
        );

        $this->assertTrue($template->hasSlot('A'));
        $this->assertFalse($template->hasSlot('B'));
        $this->assertTrue($template->hasSlot('C'));
        $this->assertFalse($template->hasSlot('D'));

        $this->assertSame(
            '<rendered frontend_module 1>,<rendered content_element 5>',
            (string) $template->getSlot('A'),
        );

        $this->assertSame(
            '<rendered content_element 3>',
            (string) $template->getSlot('C'),
        );
    }

    public function testBuildWithCustomLayoutTemplate(): void
    {
        $template = $this
            ->getContentCompositionBuilder()
            ->useCustomLayoutTemplate('page/foo')
            ->addArticleToSlot('A')
            ->addElementToSlot('A', 10)
            ->addElementToSlot('A', 20, false)
            ->buildLayoutTemplate()
        ;

        $this->assertSame('page/foo', $template->getName());

        $this->assertSame(
            [
                'A' => [
                    ['type' => 'frontend_module', 'id' => 0],
                    ['type' => 'content_element', 'id' => 10],
                    ['type' => 'frontend_module', 'id' => 20],
                ],
            ],
            $template->getData()['element_references'],
        );
    }

    public function testBuildWithCustomRenderers(): void
    {
        $renderer = $this->createMock(RendererInterface::class);
        $renderer
            ->expects($this->once())
            ->method('render')
            ->with('@Contao/<template>.html.twig', $this->anything())
            ->willReturn('<content>')
        ;

        $slotRenderer = $this->createMock(RendererInterface::class);
        $slotRenderer
            ->expects($this->once())
            ->method('render')
            ->with(
                '@Contao/<slot-template>.html.twig',
                [
                    '_slot_name' => 'A',
                    'references' => [['type' => 'content_element', 'id' => 1]],
                ],
            )
            ->willReturn('<slot A>')
        ;

        $template = $this
            ->getContentCompositionBuilder()
            ->setRenderer($renderer)
            ->setSlotRenderer($slotRenderer)
            ->setSlotTemplate('<slot-template>')
            ->addElementToSlot('A', 1)
            ->buildLayoutTemplate()
        ;

        $this->assertSame('<slot A>', (string) $template->getSlot('A'));
        $this->assertSame('<content>', $template->getResponse()->getContent());
    }

    public function testPreloadsReaderModulesBeforeRenderingSlots(): void
    {
        $layout = $this->createClassWithPropertiesStub(LayoutModel::class, [
            'id' => 1,
            'pid' => 42,
            'defaultImageDensities' => '<densities>',
            'template' => '<template>',
            'type' => 'modern',
            'modules' => serialize([
                ['enable' => true, 'mod' => 'content-3', 'col' => 'hero'],
                ['enable' => true, 'mod' => '0', 'col' => 'main'],
                ['enable' => true, 'mod' => '7', 'col' => 'main'],
                ['enable' => true, 'mod' => '8', 'col' => 'main'],
            ]),
        ]);

        $readerModule = $this->createClassWithPropertiesStub(ModuleModel::class, ['id' => 7, 'type' => 'test_reader']);
        $navigationModule = $this->createClassWithPropertiesStub(ModuleModel::class, ['id' => 8, 'type' => 'navigation']);

        $moduleModelAdapter = $this->createAdapterMock(['findMultipleByIds']);
        $moduleModelAdapter
            ->expects($this->once())
            ->method('findMultipleByIds')
            ->with([7, 8])
            ->willReturn(new Collection([$readerModule, $navigationModule], 'tl_module'))
        ;

        $moduleAdapter = $this->createAdapterStub(['findClass']);
        $moduleAdapter
            ->method('findClass')
            ->willReturnMap([
                ['test_reader', ModuleProxy::class],
                ['navigation', ModuleNavigation::class],
            ])
        ;

        $result = $this->createStub(Result::class);
        $result
            ->method('fetchAllAssoc')
            ->willReturn([
                ['id' => 11, 'type' => 'test_reader', 'column' => 'main'],
                ['id' => 12, 'type' => 'navigation', 'column' => 'main'],
            ])
        ;

        $contentModelAdapter = $this->createAdapterMock(['findModulesByArticleByPublishedPidAndColumns']);
        $contentModelAdapter
            ->expects($this->once())
            ->method('findModulesByArticleByPublishedPidAndColumns')
            ->with(5, ['main'])
            ->willReturn($result)
        ;

        $calls = [];

        $controllerAdapter = $this->createAdapterMock(['getFrontendModule', 'getContentElement']);
        $controllerAdapter
            ->expects($this->once())
            ->method('getFrontendModule')
            ->with($readerModule, 'main')
            ->willReturnCallback(
                static function () use (&$calls): string {
                    $calls[] = 'preload module 7';

                    return '<reader module>';
                },
            )
        ;

        $controllerAdapter
            ->expects($this->once())
            ->method('getContentElement')
            ->with(11, 'main')
            ->willReturnCallback(
                static function () use (&$calls): string {
                    $calls[] = 'preload content element 11';

                    return '<reader element>';
                },
            )
        ;

        $slotParameters = [];

        $renderer = $this->createStub(RendererInterface::class);
        $renderer
            ->method('render')
            ->willReturnCallback(
                static function (string $template, array $parameters) use (&$calls, &$slotParameters): string {
                    $calls[] = "render slot {$parameters['_slot_name']}";
                    $slotParameters[$parameters['_slot_name']] = $parameters;

                    return '<slot>';
                },
            )
        ;

        $compositor = new FragmentCompositor();
        $compositor->addPreload('contao.frontend_module.test_reader');

        $container = new ContainerBuilder();
        $container->set('contao.fragment.compositor', $compositor);

        System::setContainer($container);

        $requestStack = new RequestStack();
        $requestStack->push(new Request(attributes: ['auto_item' => 'foo']));

        $page = $this->createClassWithPropertiesStub(PageModel::class, ['id' => 5, 'layout' => 1, 'language' => 'en']);

        $framework = $this->mockFramework($layout, [
            ModuleModel::class => $moduleModelAdapter,
            Module::class => $moduleAdapter,
            ContentModel::class => $contentModelAdapter,
            Controller::class => $controllerAdapter,
        ]);

        $template = $this
            ->getContentCompositionBuilder($framework, $page, requestStack: $requestStack)
            ->setSlotRenderer($renderer)
            ->buildLayoutTemplate()
        ;

        $this->assertSame('<slot>', (string) $template->getSlot('hero'));
        $this->assertSame('<slot>', (string) $template->getSlot('main'));

        $this->assertSame(
            ['preload module 7', 'preload content element 11', 'render slot hero', 'render slot main'],
            $calls,
        );

        $this->assertSame(
            [
                '_slot_name' => 'hero',
                'references' => [['type' => 'content_element', 'id' => 3]],
                '_preloaded_content_elements' => [11 => '<reader element>'],
            ],
            $slotParameters['hero'],
        );

        $this->assertSame(
            [
                '_slot_name' => 'main',
                'references' => [
                    ['type' => 'frontend_module', 'id' => 0],
                    ['type' => 'frontend_module', 'id' => 7],
                    ['type' => 'frontend_module', 'id' => 8],
                ],
                '_preloaded_modules' => [7 => '<reader module>'],
                '_preloaded_content_elements' => [11 => '<reader element>'],
            ],
            $slotParameters['main'],
        );
    }

    public function testDoesNotPreloadModulesWithoutRequest(): void
    {
        $slotRenderer = $this->createMock(RendererInterface::class);
        $slotRenderer
            ->expects($this->once())
            ->method('render')
            ->with(
                '@Contao/page/_element_group.html.twig',
                [
                    '_slot_name' => 'main',
                    'references' => [
                        ['type' => 'frontend_module', 'id' => 0],
                        ['type' => 'frontend_module', 'id' => 7],
                    ],
                ],
            )
            ->willReturn('<slot>')
        ;

        $template = $this
            ->getContentCompositionBuilder()
            ->setSlotRenderer($slotRenderer)
            ->addArticleToSlot('main')
            ->addElementToSlot('main', 7, false)
            ->buildLayoutTemplate()
        ;

        $this->assertSame('<slot>', (string) $template->getSlot('main'));
    }

    public function testTestWithCustomImageDensities(): void
    {
        $pictureFactory = $this->createMock(PictureFactory::class);
        $pictureFactory
            ->expects($this->once())
            ->method('setDefaultDensities')
            ->with('<custom-densities>')
        ;

        $previewFactory = $this->createMock(PreviewFactory::class);
        $previewFactory
            ->expects($this->once())
            ->method('setDefaultDensities')
            ->with('<custom-densities>')
        ;

        $this->getContentCompositionBuilder(pictureFactory: $pictureFactory, previewFactory: $previewFactory)
            ->setDefaultImageDensities('<custom-densities>')
            ->buildLayoutTemplate()
        ;
    }

    public function testDispatchesLayoutEvent(): void
    {
        $layout = $this->createClassWithPropertiesStub(LayoutModel::class, [
            'id' => 1,
            'pid' => 42,
            'defaultImageDensities' => '<densities>',
            'template' => '<template>',
            'type' => 'modern',
        ]);

        $framework = $this->mockFramework($layout);
        $page = $this->createClassWithPropertiesStub(PageModel::class, ['layout' => 1]);

        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher
            ->expects($this->once())
            ->method('dispatch')
            ->with($this->callback(
                function (LayoutEvent $event) use ($page, $layout) {
                    $this->assertSame($page, $event->getPage());
                    $this->assertSame($layout, $event->getLayout());

                    return true;
                },
            ))
        ;

        $this->getContentCompositionBuilder($framework, $page, eventDispatcher: $eventDispatcher)
            ->buildLayoutTemplate()
        ;
    }

    private function getContentCompositionBuilder(ContaoFramework|null $framework = null, PageModel|null $page = null, LoggerInterface|null $logger = null, PictureFactory|null $pictureFactory = null, PreviewFactory|null $previewFactory = null, RequestStack|null $requestStack = null, LocaleAwareInterface|null $translator = null, EventDispatcherInterface|null $eventDispatcher = null, ResponseContextAccessor|null $responseContextAccessor = null, CoreResponseContextFactory|null $responseContextFactory = null): ContentCompositionBuilder
    {
        $page ??= $this->createClassWithPropertiesStub(PageModel::class, [
            'layout' => 1,
            'language' => 'en',
        ]);

        $contaoContext = $this->createStub(ContaoContext::class);
        $contaoContext
            ->method('getStaticUrl')
            ->willReturn('https://static-url/')
        ;

        if (!$responseContextFactory) {
            $responseContextFactory = $this->createStub(CoreResponseContextFactory::class);
            $responseContextFactory
                ->method('createContaoWebpageResponseContext')
                ->willReturn(new ResponseContext())
            ;
        }

        return new ContentCompositionBuilder(
            $framework ?? $this->mockFramework(),
            $logger ?? $this->createStub(LoggerInterface::class),
            $pictureFactory ?? $this->createStub(PictureFactory::class),
            $previewFactory ?? $this->createStub(PreviewFactory::class),
            $contaoContext,
            $this->createStub(RendererInterface::class),
            $requestStack ?? $this->createStub(RequestStack::class),
            $translator ?? $this->createStub(LocaleAwareInterface::class),
            $eventDispatcher ?? $this->createStub(EventDispatcherInterface::class),
            $responseContextAccessor ?? $this->createStub(ResponseContextAccessor::class),
            $responseContextFactory,
            $page,
        );
    }

    private function mockFramework(LayoutModel|null $layout = null, array $adapters = []): ContaoFramework
    {
        $layout ??= $this->createClassWithPropertiesStub(LayoutModel::class, [
            'id' => 1,
            'pid' => 42,
            'defaultImageDensities' => '<densities>',
            'template' => '<template>',
            'type' => 'modern',
        ]);

        $layoutAdapter = $this->createAdapterStub(['findById']);
        $layoutAdapter
            ->method('findById')
            ->willReturnCallback(static fn (int $id) => $layout->id === $id ? $layout : null)
        ;

        $theme = $this->createClassWithPropertiesStub(ThemeModel::class, [
            'id' => 42,
            'templates' => '<templates-dir>',
        ]);

        $themeAdapter = $this->createAdapterStub(['findById']);
        $themeAdapter
            ->method('findById')
            ->willReturnCallback(static fn (int $id) => 42 === $id ? $theme : null)
        ;

        $systemAdapter = $this->createAdapterMock(['loadLanguageFile']);
        $systemAdapter
            ->expects($this->once())
            ->method('loadLanguageFile')
            ->with('default')
        ;

        $framework = $this->createContaoFrameworkMock([
            LayoutModel::class => $layoutAdapter,
            ThemeModel::class => $themeAdapter,
            System::class => $systemAdapter,
            ...$adapters,
        ]);

        $framework
            ->expects($this->once())
            ->method('initialize')
        ;

        return $framework;
    }
}
