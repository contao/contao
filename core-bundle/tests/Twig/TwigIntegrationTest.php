<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Twig;

use Contao\Config;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\InsertTag\InsertTagParser;
use Contao\CoreBundle\Routing\ScopeMatcher;
use Contao\CoreBundle\String\RecordingHtmlAttributes;
use Contao\CoreBundle\Tests\TestCase;
use Contao\CoreBundle\Twig\Extension\ContaoExtension;
use Contao\CoreBundle\Twig\Global\ContaoVariable;
use Contao\CoreBundle\Twig\Inspector\InspectorNodeVisitor;
use Contao\CoreBundle\Twig\Inspector\Storage;
use Contao\CoreBundle\Twig\Interop\ContextFactory;
use Contao\CoreBundle\Twig\Loader\ContaoFilesystemLoader;
use Contao\CoreBundle\Twig\Runtime\AutolinkRuntime;
use Contao\CoreBundle\Twig\Runtime\HighlighterRuntime;
use Contao\CoreBundle\Twig\Runtime\InsertTagRuntime;
use Contao\FormRadio;
use Contao\FormText;
use Contao\System;
use Highlight\Highlighter;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;
use Twig\TwigFilter;

class TwigIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        new Filesystem()->mkdir(Path::join($this->getTempDir(), 'templates'));

        $GLOBALS['TL_FFL'] = [
            'text' => FormText::class,
        ];

        $GLOBALS['TL_LANG']['MSC'] = [
            'mandatory' => 'mandatory',
            'user' => 'user',
        ];
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove(Path::join($this->getTempDir(), 'templates'));

        unset($GLOBALS['TL_LANG'], $GLOBALS['TL_FFL'], $GLOBALS['TL_MIME']);

        $this->resetStaticProperties([ContaoFramework::class, System::class, Config::class]);

        parent::tearDown();
    }

    public function testRendersWidgets(): void
    {
        $content = "{{ strClass }}\n{{ strLabel }} {{ this.label }}\n {{ getErrorAsString }}";

        $environment = new Environment(new ArrayLoader(['@Contao/form_text.html.twig' => $content]));

        $environment->addExtension(
            new ContaoExtension(
                $environment,
                $this->createStub(ContaoFilesystemLoader::class),
                $this->createStub(ContaoVariable::class),
                new InspectorNodeVisitor($this->createStub(Storage::class), $environment),
            ),
        );

        $requestStack = new RequestStack([$request = new Request()]);

        $container = $this->getContainerWithContaoConfiguration($this->getTempDir());
        $container->set('twig', $environment);
        $container->set(ContextFactory::class, new ContextFactory($this->createStub(ScopeMatcher::class)));
        $container->set('request_stack', $requestStack);

        System::setContainer($container);

        // Render widget
        $textField = new FormText(['class' => 'my_class', 'label' => 'foo']);
        $textField->addError('bar');

        $this->assertSame("my_class error\nfoo foo\n bar", $textField->parse(), 'HTML is built correctly');
        $this->assertCount(1, $request->attributes->get('_contao_widget_errors'));
        $this->assertSame('bar', $request->attributes->get('_contao_widget_errors')[0]->getMessage());
    }

    #[DataProvider('provideFormRowTemplates')]
    public function testLinksFormValidationErrorsToTheirControls(string|null $wrapper, bool $strict): void
    {
        $environment = $this->createFormEnvironment($wrapper, $strict);

        $requestStack = new RequestStack([$request = new Request()]);
        $container = $this->getContainerWithContaoConfiguration($this->getTempDir());
        $container->set('twig', $environment);
        $container->set(ContextFactory::class, new ContextFactory($this->createStub(ScopeMatcher::class)));
        $container->set('request_stack', $requestStack);

        System::setContainer($container);

        $GLOBALS['TL_LANG']['ERR'] = [
            'digit' => '%s must contain digits.',
            'invalid' => 'Choose a listed option.',
        ];

        $render = static function (array|null $submission = null) use ($request): Crawler {
            $quantity = new FormText(['id' => 'quantity', 'name' => 'quantity', 'label' => 'Quantity', 'rgxp' => 'digit', 'help' => 'Enter whole units.']);
            $delivery = new FormRadio(['id' => 'delivery', 'name' => 'delivery', 'label' => 'Delivery', 'options' => [['value' => 'pickup', 'label' => 'Pickup']]]);

            if (null !== $submission) {
                $request->request->replace($submission);
                $quantity->validate();
                $delivery->validate();
            }

            return new Crawler($quantity->parse().$delivery->parse());
        };

        $initial = $render();
        $this->assertSame('help_ctrl_quantity', $initial->filter('input#ctrl_quantity')->attr('aria-describedby'));
        $this->assertNull($initial->filter('fieldset#ctrl_delivery')->attr('aria-describedby'));
        $this->assertCount(0, $initial->filter('p.error'));

        $invalid = $render(['quantity' => 'two', 'delivery' => 'unknown']);
        $this->assertSame('help_ctrl_quantity error_ctrl_quantity', $invalid->filter('input#ctrl_quantity')->attr('aria-describedby'));
        $this->assertSame('error_ctrl_delivery', $invalid->filter('fieldset#ctrl_delivery')->attr('aria-describedby'));
        $this->assertSame('Enter whole units.', $invalid->filter('#help_ctrl_quantity')->text());
        $this->assertCount(1, $invalid->filter('#error_ctrl_quantity'));
        $this->assertSame('Quantity must contain digits.', $invalid->filter('#error_ctrl_quantity')->text());
        $this->assertCount(1, $invalid->filter('#error_ctrl_delivery'));
        $this->assertSame('Choose a listed option.', $invalid->filter('#error_ctrl_delivery')->text());

        $corrected = $render(['quantity' => '2', 'delivery' => 'pickup']);
        $this->assertSame('help_ctrl_quantity', $corrected->filter('input#ctrl_quantity')->attr('aria-describedby'));
        $this->assertNull($corrected->filter('fieldset#ctrl_delivery')->attr('aria-describedby'));
        $this->assertCount(0, $corrected->filter('p.error'));
    }

    #[DataProvider('provideFormRowTemplates')]
    public function testPreservesAndDeduplicatesFormDescriptions(string|null $wrapper, bool $strict): void
    {
        $environment = $this->createFormEnvironment($wrapper, $strict);
        $environment->addFilter(new TwigFilter('csp_unsafe_inline_style', static fn (string $style): string => $style));
        $contextFactory = new ContextFactory($this->createStub(ScopeMatcher::class));

        foreach ([
            'captcha' => 'input#ctrl_sample',
            'checkbox' => 'fieldset#ctrl_sample',
            'password' => 'input#ctrl_sample',
            'radio' => 'fieldset#ctrl_sample',
            'range' => 'input#ctrl_sample',
            'select' => 'select#ctrl_sample',
            'text' => 'input#ctrl_sample',
            'textarea' => 'textarea#ctrl_sample',
            'upload' => 'input#ctrl_sample',
        ] as $field => $selector) {
            $isGroup = \in_array($field, ['checkbox', 'radio'], true);
            $description = 'captcha' === $field ? 'captcha_text_sample' : 'help_ctrl_sample';

            foreach (['initial' => false, 'invalid' => true, 'corrected' => false] as $state => $hasError) {
                $caller = "custom_hint\t0\ncustom_hint\r01\f1 tip&amp;&quot;&apos;scope";
                if ('initial' !== $state) {
                    $caller .= " $description error_ctrl_sample error_ctrl_sample";
                }

                $context = $contextFactory->fromData([
                    'this' => ['id' => 'sample', 'name' => 'sample', 'prefix' => 'widget', 'label' => '', 'help' => 'Sample hint.', 'type' => $field, 'value' => '', 'rows' => 2, 'cols' => 20, 'sum' => 5],
                    'getAttributes' => static fn (): string => ' aria-describedby="'.$caller.'"',
                    'hasErrors' => static fn (): bool => $hasError,
                    'getErrorAsString' => static fn (): string => 'Sample error.',
                    'getQuestion' => static fn (): string => 'Sample question.',
                    'getHash' => static fn (): string => 'sample-hash',
                    'getOptions' => static fn (): array => [['type' => 'option', 'name' => 'sample', 'id' => 'sample_option', 'checked' => '', 'value' => 'one', 'selected' => '', 'attributes' => [], 'label' => 'One']],
                    'convertDate' => static fn (string $value): string => $value,
                    'as_editor_view' => true,
                ]);

                $markup = $environment->render("@Contao/form_$field.html.twig", $context);
                $crawler = new Crawler($markup);
                $error = $hasError ? ' error_ctrl_sample' : '';
                $expected = ($isGroup ? '' : 'custom_hint 0 01 1 tip&"\'scope ').$description.$error;
                $this->assertSame($expected, $crawler->filter($selector)->attr('aria-describedby'), "$field: $state");
                $this->assertCount(1, $crawler->filter("#$description"), "$field: $state");
                $this->assertCount($hasError ? 1 : 0, $crawler->filter('p.error#error_ctrl_sample'), "$field: $state");

                if ($isGroup) {
                    $this->assertCount(0, $crawler->filter("$selector input[aria-describedby]"), "$field: $state");
                } else {
                    $this->assertStringContainsString('aria-describedby="custom_hint 0 01 1 tip&amp;&quot;&apos;scope '.$description.$error.'"', $markup, "$field: $state");
                }
            }
        }
    }

    private function createFormEnvironment(string|null $wrapper, bool $strict): Environment
    {
        $loader = new FilesystemLoader();
        $loader->addPath(__DIR__.'/../../contao/templates', 'Contao');

        if (null !== $wrapper) {
            $loader = new ChainLoader([new ArrayLoader(['@Contao/form_row.html.twig' => $wrapper]), $loader]);
        }

        $environment = new Environment($loader, ['strict_variables' => $strict]);
        $filesystemLoader = $this->createStub(ContaoFilesystemLoader::class);
        $filesystemLoader->method('getAllDynamicParentsByThemeSlug')->willReturn(['' => '@Contao/form_row.html.twig']);
        $environment->addExtension(
            new ContaoExtension(
                $environment,
                $filesystemLoader,
                $this->createStub(ContaoVariable::class),
                new InspectorNodeVisitor($this->createStub(Storage::class), $environment),
            ),
        );

        $parser = $this->createStub(InsertTagParser::class);
        $parser->method('replace')->willReturnCallback(static fn (string $text): string => $text);
        $environment->addRuntimeLoader(new FactoryRuntimeLoader([InsertTagRuntime::class => static fn () => new InsertTagRuntime($parser)]));
        $environment->addFilter(new TwigFilter('sanitize_html', static fn (string $text): string => $text));

        return $environment;
    }

    public static function provideFormRowTemplates(): iterable
    {
        $legacyWrapper = <<<'TWIG'
            <div class="custom-form-row">
                {% block label %}{% endblock %}
                {% block field %}{% endblock %}
            </div>
            TWIG;

        yield 'default wrapper' => [null, false];
        yield 'legacy theme override' => [$legacyWrapper, false];
        yield 'strict legacy theme override' => [$legacyWrapper, true];
    }

    public function testReplaysAttributesAcrossTemplateInheritance(): void
    {
        $environment = new Environment(
            new ArrayLoader([
                'parent.html.twig' => '{% block attributes %}{% set attributes = attrs({class: "foo bar", title: "<safe>", "data-controller": "parent"}).mergeWith(attributes|default) %}<div{{ attributes }}></div>{% endblock %}',
                'child.html.twig' => '{% extends "parent.html.twig" %}{% block attributes %}{% set attributes = attrs().removeClass("foo").add("data-controller", "contao--collection contao--fragment") %}{{ parent() }}{% endblock %}',
            ]),
            ['autoescape' => 'html'],
        );

        $environment->addExtension(
            new ContaoExtension(
                $environment,
                $this->createStub(ContaoFilesystemLoader::class),
                $this->createStub(ContaoVariable::class),
                new InspectorNodeVisitor($this->createStub(Storage::class), $environment),
            ),
        );

        $this->assertInstanceOf(RecordingHtmlAttributes::class, ($environment->getFunction('attrs')->getCallable())());
        $this->assertSame('<div class="bar" title="&lt;safe&gt;" data-controller="parent contao--collection contao--fragment"></div>', $environment->render('child.html.twig'));
    }

    public function testRendersAttributes(): void
    {
        $templateContent = <<<'TEMPLATE'
            <div{{ attrs(attributes).addClass('foo').mergeWith(cssId) }}>
              <h1{{ attrs() }}>
                <span{{ attrs({'data-x': 'y'}).setIfExists('style', style).set('data-bar', 'bar') }}>{{ headline }}</span>
              </h1>
              <p{{ attrs(paragraph_attributes) }}>{{ text }}</p>
            </div>
            TEMPLATE;

        $expectedOutput = <<<'TEMPLATE'
            <div class="block foo" data-thing="42" id="my-id">
              <h1>
                <span data-x="y" data-bar="bar">Test headline</span>
              </h1>
              <p class="rte">Some text</p>
            </div>
            TEMPLATE;

        $environment = new Environment(new ArrayLoader(['test.html.twig' => $templateContent]));

        $environment->addExtension(
            new ContaoExtension(
                $environment,
                $this->createStub(ContaoFilesystemLoader::class),
                $this->createStub(ContaoVariable::class),
                new InspectorNodeVisitor($this->createStub(Storage::class), $environment),
            ),
        );

        $output = $environment->render('test.html.twig', [
            'attributes' => ['class' => 'block', 'data-thing' => 42],
            'cssId' => ' id="my-id"',
            'paragraph_attributes' => ' class="rte"',
            'style' => '',
            'headline' => 'Test headline',
            'text' => 'Some text',
        ]);

        $this->assertSame($expectedOutput, $output);
    }

    public function testHighlightsCode(): void
    {
        $templateContent = <<<'TEMPLATE'
            <h2>js</h2>
            <pre>
                {{ code|highlight('js') }}
            </pre>

            {% set highlighted = code|highlight_auto(['php', 'c++']) %}
            <h2>{{ highlighted.language }}</h2>
            <pre>
                {{ highlighted }}
            </pre>
            TEMPLATE;

        $expectedOutput = <<<'TEMPLATE'
            <h2>js</h2>
            <pre>
                <span class="hljs-function"><span class="hljs-keyword">function</span> <span class="hljs-title">foo</span>(<span class="hljs-params"></span>) </span>{ <span class="hljs-keyword">return</span> <span class="hljs-string">"&lt;b&gt;ar"</span>; };
            </pre>

            <h2>php</h2>
            <pre>
                <span class="hljs-function"><span class="hljs-keyword">function</span> <span class="hljs-title">foo</span><span class="hljs-params">()</span> </span>{ <span class="hljs-keyword">return</span> <span class="hljs-string">"&lt;b&gt;ar"</span>; };
            </pre>
            TEMPLATE;

        $environment = new Environment(new ArrayLoader(['test.html.twig' => $templateContent]));
        $environment->addRuntimeLoader(new FactoryRuntimeLoader([HighlighterRuntime::class => static fn () => new HighlighterRuntime()]));

        $environment->addExtension(
            new ContaoExtension(
                $environment,
                $this->createStub(ContaoFilesystemLoader::class),
                $this->createStub(ContaoVariable::class),
                new InspectorNodeVisitor($this->createStub(Storage::class), $environment),
            ),
        );

        $output = $environment->render('test.html.twig', [
            'code' => 'function foo() { return "<b>ar"; };',
        ]);

        $this->assertSame($expectedOutput, $output);

        $this->resetStaticProperties([Highlighter::class]);
    }

    public function testPreservesSafetyInInsertTagFilters(): void
    {
        $templateContent = <<<'TEMPLATE'
            {{ '<i>foo</i>{{br}}'|insert_tag_html }}
            {{ unsafe|insert_tag|raw }}
            {{ unsafe|insert_tag_html }}
            TEMPLATE;

        // With 'preserve_safety' set, we expect the unescaped versions in the first two
        // lines, while the unsafe parameter is still escaped (last line):
        $expectedOutput = <<<'TEMPLATE'
            <i>foo</i><br>
            <i>foo</i><br>
            &lt;i&gt;foo&lt;/i&gt;<br>
            TEMPLATE;

        $parser = $this->createStub(InsertTagParser::class);
        $parser
            ->method('replace')
            ->willReturnCallback(
                static fn (string $input): string => match ($input) {
                    '<i>foo</i>{{br}}' => '<i>foo</i><br>',
                    '&lt;i&gt;foo&lt;/i&gt;{{br}}' => '&lt;i&gt;foo&lt;/i&gt;<br>',
                    default => $input,
                },
            )
        ;
        $parser
            ->method('replaceInline')
            ->willReturnCallback(
                static fn (string $input): string => match ($input) {
                    '<i>foo</i>{{br}}' => '<i>foo</i><br>',
                    '&lt;i&gt;foo&lt;/i&gt;{{br}}' => '&lt;i&gt;foo&lt;/i&gt;<br>',
                    default => $input,
                },
            )
        ;

        $environment = new Environment(new ArrayLoader(['test.html.twig' => $templateContent]));
        $environment->addRuntimeLoader(new FactoryRuntimeLoader([InsertTagRuntime::class => static fn () => new InsertTagRuntime($parser)]));

        $environment->addExtension(
            new ContaoExtension(
                $environment,
                $this->createStub(ContaoFilesystemLoader::class),
                $this->createStub(ContaoVariable::class),
                new InspectorNodeVisitor($this->createStub(Storage::class), $environment),
            ),
        );

        $output = $environment->render('test.html.twig', ['unsafe' => '<i>foo</i>{{br}}']);

        $this->assertSame($expectedOutput, $output);
    }

    #[DataProvider('provideDeserializeFilterValues')]
    public function testDeserializeFilter(mixed $values, string $expectedOutput): void
    {
        $templateContent = <<<'TEMPLATE'
            <ul>
                {%- for key, value in values|deserialize ~%}
                <li>{{ key }}: {{ value }}</li>
                {%- endfor ~%}
            </ul>
            TEMPLATE;

        $environment = new Environment(new ArrayLoader(['test.html.twig' => $templateContent]));

        $environment->addExtension(
            new ContaoExtension(
                $environment,
                $this->createStub(ContaoFilesystemLoader::class),
                $this->createStub(ContaoVariable::class),
                new InspectorNodeVisitor($this->createStub(Storage::class), $environment),
            ),
        );

        $output = $environment->render('test.html.twig', [
            'values' => $values,
        ]);

        $this->assertSame($expectedOutput, $output);
    }

    public static function provideDeserializeFilterValues(): iterable
    {
        yield [
            serialize(['key1' => 'value1', 'key2' => 2]),
            <<<'HTML'
                <ul>
                    <li>key1: value1</li>
                    <li>key2: 2</li>
                </ul>
                HTML,
        ];

        yield [
            serialize(['value1', 2]),
            <<<'HTML'
                <ul>
                    <li>0: value1</li>
                    <li>1: 2</li>
                </ul>
                HTML,
        ];

        yield [
            ['key1' => 'value1', 'key2' => 2],
            <<<'HTML'
                <ul>
                    <li>key1: value1</li>
                    <li>key2: 2</li>
                </ul>
                HTML,
        ];

        yield [
            ['value1', 2],
            <<<'HTML'
                <ul>
                    <li>0: value1</li>
                    <li>1: 2</li>
                </ul>
                HTML,
        ];

        yield [
            'string',
            <<<'HTML'
                <ul>
                    <li>0: string</li>
                </ul>
                HTML,
        ];

        yield [
            123,
            <<<'HTML'
                <ul>
                    <li>0: 123</li>
                </ul>
                HTML,
        ];

        yield [
            '',
            <<<'HTML'
                <ul>
                </ul>
                HTML,
        ];

        yield [
            null,
            <<<'HTML'
                <ul>
                </ul>
                HTML,
        ];
    }

    public function testAutolinkUrls(): void
    {
        $templateContent = <<<'TEMPLATE'
            <div class="comment">
                {{ comment|autolink_url }}
            </div>
            TEMPLATE;

        $expectedOutput = <<<'TEMPLATE'
            <div class="comment">
                Also see &lt;b&gt;<a href="https://example.com" target="_blank" rel="noreferrer noopener">https://example.com</a>&lt;/b&gt; for the full setup guide. If that one is down, the mirror at <a href="https://example.org" target="_blank" rel="noreferrer noopener">example.org</a> has the same content, just a &lt;b&gt;slightly older version&lt;/b&gt;.
            </div>
            TEMPLATE;

        $runtime = $this->getContainerWithContaoConfiguration()->get('contao.twig.autolink_runtime');

        $environment = new Environment(new ArrayLoader(['test.html.twig' => $templateContent]));
        $environment->addRuntimeLoader(new FactoryRuntimeLoader([AutolinkRuntime::class => static fn () => $runtime]));

        $environment->addExtension(
            new ContaoExtension(
                $environment,
                $this->createStub(ContaoFilesystemLoader::class),
                $this->createStub(ContaoVariable::class),
                new InspectorNodeVisitor($this->createStub(Storage::class), $environment),
            ),
        );

        $output = $environment->render('test.html.twig', [
            'comment' => 'Also see <b>https://example.com</b> for the full setup guide. If that one is down, the mirror at example.org has the same content, just a <b>slightly older version</b>.',
        ]);

        $this->assertSame($expectedOutput, $output);
    }

    public function testLanguageTagFilter(): void
    {
        $templateContent = <<<'TEMPLATE'
            <html lang="{{ locale|language_tag }}">
            TEMPLATE;

        $expectedOutput = <<<'TEMPLATE'
            <html lang="en-US">
            TEMPLATE;

        $environment = new Environment(new ArrayLoader(['test.html.twig' => $templateContent]));

        $environment->addExtension(
            new ContaoExtension(
                $environment,
                $this->createStub(ContaoFilesystemLoader::class),
                $this->createStub(ContaoVariable::class),
                new InspectorNodeVisitor($this->createStub(Storage::class), $environment),
            ),
        );

        $output = $environment->render('test.html.twig', [
            'locale' => 'en_US@currency=eur',
        ]);

        $this->assertSame($expectedOutput, $output);
    }
}
