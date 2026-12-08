<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\InsertTag;

use Contao\Config;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\InsertTag\ChunkedText;
use Contao\CoreBundle\InsertTag\Exception\RecursionException;
use Contao\CoreBundle\InsertTag\Flag\StringUtilFlag;
use Contao\CoreBundle\InsertTag\InsertTagParser;
use Contao\CoreBundle\InsertTag\InsertTagResult;
use Contao\CoreBundle\InsertTag\InsertTagSubscription;
use Contao\CoreBundle\InsertTag\OutputType;
use Contao\CoreBundle\InsertTag\ParsedInsertTag;
use Contao\CoreBundle\InsertTag\ResolvedInsertTag;
use Contao\CoreBundle\InsertTag\Resolver\FragmentInsertTag;
use Contao\CoreBundle\InsertTag\Resolver\IfLanguageInsertTag;
use Contao\CoreBundle\InsertTag\Resolver\InsertTagResolverNestedResolvedInterface;
use Contao\CoreBundle\InsertTag\Resolver\LegacyInsertTag;
use Contao\CoreBundle\Routing\PageFinder;
use Contao\CoreBundle\Security\Authentication\Token\TokenChecker;
use Contao\CoreBundle\Tests\TestCase;
use Contao\InsertTags;
use Contao\System;
use Contao\TestCase\HookHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Controller\ControllerReference;
use Symfony\Component\HttpKernel\Fragment\FragmentHandler;
use Symfony\Contracts\Translation\TranslatorInterface;

class InsertTagParserTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $requestStack = new RequestStack([new Request()]);

        $container = $this->getContainerWithContaoConfiguration($this->getTempDir());
        $container->set('contao.security.token_checker', $this->createStub(TokenChecker::class));
        $container->set('monolog.logger.contao.error', $this->createStub(LoggerInterface::class));
        $container->set('request_stack', $requestStack);

        System::setContainer($container);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TL_MIME'], $GLOBALS['TL_HOOKS']);

        $this->resetStaticProperties([InsertTags::class, System::class, Config::class]);

        parent::tearDown();
    }

    public function testReplace(): void
    {
        $parser = $this->getInsertTagParser();

        $this->assertSame('<br>', $parser->replace('{{br}}'));
        $this->assertSame([[ChunkedText::TYPE_RAW, '<br>']], iterator_to_array($parser->replaceChunked('{{br}}')));
    }

    public function testReplaceUnknown(): void
    {
        $parser = $this->getInsertTagParser();

        $this->assertSame('{{doesnotexist}}', $parser->replace('{{doesnotexist}}'));
        $this->assertSame([[ChunkedText::TYPE_TEXT, '{{doesnotexist}}']], iterator_to_array($parser->replaceChunked('{{doesnotexist}}')));
    }

    public function testRender(): void
    {
        $parser = $this->getInsertTagParser();
        $parser->addSubscription(new InsertTagSubscription(new LegacyInsertTag(System::getContainer()), '__invoke', 'env', null, true, false));

        $this->assertSame('<br>', $parser->renderTag('br')->getValue());
        $this->assertSame('', $parser->renderTag('env::empty-insert-tag')->getValue());
        $this->assertSame('{{does_not_exist}}', $parser->renderTag('does_not_exist')->getValue());

        $this->expectExceptionMessage('Rendering a single insert tag has to return a single chunk');
        $this->expectUserDeprecationMessageMatches('/Invalid insert tag name/');

        $parser->renderTag('br}}foo{{br');
    }

    public function testParseTag(): void
    {
        $parser = $this->getInsertTagParser();
        $insertTag = $parser->parseTag('insert_tag::first::second::foo=bar::baz[]=1::baz[]=1.23|flag1|flag2');

        $this->assertInstanceOf(ResolvedInsertTag::class, $insertTag);
        $this->assertSame('insert_tag', $insertTag->getName());
        $this->assertSame('first', $insertTag->getParameters()->get(0));
        $this->assertSame('second', $insertTag->getParameters()->get(1));
        $this->assertSame('bar', $insertTag->getParameters()->get('foo'));
        $this->assertSame('1', $insertTag->getParameters()->get('baz[]'));
        $this->assertSame(1, $insertTag->getParameters()->getScalar('baz[]'));
        $this->assertSame('1', $insertTag->getParameters()->all('baz[]')[0]);
        $this->assertSame(1, $insertTag->getParameters()->allScalar('baz[]')[0]);
        $this->assertSame('1.23', $insertTag->getParameters()->all('baz[]')[1]);
        $this->assertSame(1.23, $insertTag->getParameters()->allScalar('baz[]')[1]);
        $this->assertSame('flag1', $insertTag->getFlags()[0]->getName());
        $this->assertSame('flag2', $insertTag->getFlags()[1]->getName());

        $insertTag = $parser->parseTag('insert_tag::param::foo={{bar::param|flag1}}|flag2');

        $this->assertInstanceOf(ParsedInsertTag::class, $insertTag);
        $this->assertSame('insert_tag', $insertTag->getName());
        $this->assertSame('param', $insertTag->getParameters()->get(0)->get(0));
        $this->assertSame('bar', $insertTag->getParameters()->get(1)->get(1)->getName());
        $this->assertSame('bar', $insertTag->getParameters()->get('foo')->get(0)->getName());
        $this->assertSame('flag1', $insertTag->getParameters()->get('foo')->get(0)->getFlags()[0]->getName());
        $this->assertSame('flag2', $insertTag->getFlags()[0]->getName());
    }

    public function testParse(): void
    {
        $parser = $this->getInsertTagParser();
        $sequence = $parser->parse('foo{{insert_tag::a{{first}}b::a{{second}}b::foo=bar::baz[]={{value|valflag}}::baz[]=1.23|flag1|flag2}}bar{{baz}}');

        $this->assertSame('foo', $sequence->get(0));
        $this->assertSame('insert_tag', $sequence->get(1)->getName());
        $this->assertSame('a{{first}}b', $sequence->get(1)->getParameters()->get(0)->serialize());
        $this->assertSame('first', $sequence->get(1)->getParameters()->get(0)->get(1)->getName());
        $this->assertSame('a{{second}}b', $sequence->get(1)->getParameters()->get(1)->serialize());
        $this->assertSame('second', $sequence->get(1)->getParameters()->get(1)->get(1)->getName());
        $this->assertSame('bar', $sequence->get(1)->getParameters()->get('foo')->get(0));
        $this->assertSame('{{value|valflag}}', $sequence->get(1)->getParameters()->get('baz[]')->serialize());
        $this->assertSame('value', $sequence->get(1)->getParameters()->get('baz[]')->get(0)->getName());
        $this->assertSame('valflag', $sequence->get(1)->getParameters()->get('baz[]')->get(0)->getFlags()[0]->getName());
        $this->assertSame('1.23', $sequence->get(1)->getParameters()->all('baz[]')[1]->serialize());
        $this->assertSame('flag1', $sequence->get(1)->getFlags()[0]->getName());
        $this->assertSame('flag2', $sequence->get(1)->getFlags()[1]->getName());
        $this->assertSame('bar', $sequence->get(2));
        $this->assertSame('baz', $sequence->get(3)->getName());
    }

    public function testRenderMixedCase(): void
    {
        $parser = $this->getInsertTagParser();

        $this->expectUserDeprecationMessageMatches('/Insert tags with uppercase letters/');

        $this->assertSame('<br>', $parser->renderTag('bR')->getValue());
    }

    public function testReplaceFragment(): void
    {
        $handler = $this->createStub(FragmentHandler::class);
        $parser = new InsertTagParser($this->createStub(ContaoFramework::class), $this->createStub(LoggerInterface::class), $handler);

        $handler
            ->method('render')
            ->willReturnCallback(
                static function (ControllerReference|string $reference, string $renderer) use ($parser) {
                    if ('esi' === $renderer) {
                        $src = rawurlencode($reference->attributes['insertTag']);

                        return "<$renderer:include src=\"$src\" />";
                    }

                    return $parser->replaceInline(urldecode($reference));
                },
            )
        ;

        System::getContainer()->set('fragment.handler', $handler);

        $parser->addSubscription(new InsertTagSubscription(new FragmentInsertTag($this->createStub(RequestStack::class), $handler, $this->createStub(PageFinder::class)), '__invoke', 'fragment', null, false, false));
        $parser->addSubscription(new InsertTagSubscription(new LegacyInsertTag(System::getContainer()), '__invoke', 'br', null, true, false));

        $this->assertSame('<esi:include src="%7B%7Bbr%7D%7D" />', $parser->replace('{{fragment::{{br}}}}'));
        $this->assertSame([[ChunkedText::TYPE_RAW, '<esi:include src="%7B%7Bbr%7D%7D" />']], iterator_to_array($parser->replaceChunked('{{fragment::{{br}}}}')));

        $this->assertSame('<br>', $parser->replaceInline('{{fragment::{{br}}}}'));
        $this->assertSame([[ChunkedText::TYPE_RAW, '<br>']], iterator_to_array($parser->replaceInlineChunked('{{fragment::{{br}}}}')));
    }

    public function testSimpleInsertTag(): void
    {
        $parser = $this->getInsertTagParser();

        HookHelper::registerInsertTagsHook(
            function (string $tag) {
                $this->assertSame('tag', $tag);

                return 'baz';
            },
        );

        $result = $parser->replaceInline('foo {{tag}} bar');
        $this->assertSame('foo baz bar', $result);
    }

    #[DataProvider('getInsertTagOutputTypes')]
    public function testInsertTagOutputTypes(OutputType $outputType, string $source, string $expected): void
    {
        $parser = $this->getInsertTagParser();
        $parser->addSubscription(
            new InsertTagSubscription(
                new class implements InsertTagResolverNestedResolvedInterface {
                    public function __invoke(ResolvedInsertTag $insertTag): InsertTagResult
                    {
                        return new InsertTagResult($insertTag->getParameters()->get(1), OutputType::{$insertTag->getParameters()->get(0)});
                    }
                },
                '__invoke',
                'type',
                null,
                true,
                false,
            ),
        );

        $this->assertSame($expected, $parser->replaceInline($source, $outputType));
    }

    public static function getInsertTagOutputTypes(): iterable
    {
        yield [
            OutputType::html,
            '<div>{{type::html::<br>}}</div>',
            '<div><br></div>',
        ];

        yield [
            OutputType::html,
            '<div>{{type::text::<br>}}</div>',
            '<div>&lt;br&gt;</div>',
        ];

        yield [
            OutputType::html,
            '<div>{{type::url::<br>}}</div>',
            '<div>&lt;br&gt;</div>',
        ];

        yield [
            OutputType::text,
            '<< {{type::text::I <3 Contao}} >>',
            '<< I <3 Contao >>',
        ];

        yield [
            OutputType::text,
            '<< {{type::html::I &lt;3<br foo="bar">Contao}} >>',
            "<< I <3\nContao >>",
        ];

        yield [
            OutputType::url,
            '{{type::url::https://example.com/foo?bar=baz}}',
            'https://example.com/foo?bar=baz',
        ];

        yield [
            OutputType::url,
            '/foo?bar={{type::html::<b>baz&amp;foo</b>}}',
            '/foo?bar=%3Cb%3Ebaz%26foo%3C%2Fb%3E',
        ];

        yield [
            OutputType::url,
            '{{type::html::/foo?bar=baz&amp;foo=bär€}}',
            '/foo?bar=baz&foo=b%C3%A4r%E2%82%AC',
        ];

        yield [
            OutputType::url,
            'x={{type::html::/foo?bar=baz&amp;foo=bär€}}',
            'x=%2Ffoo%3Fbar%3Dbaz%26foo%3Db%C3%A4r%E2%82%AC',
        ];

        yield [
            OutputType::url,
            '{{type::html::https&colon;//example.com/foo?bar=baz&amp;foo=bär€}}',
            'https://example.com/foo?bar=baz&foo=b%C3%A4r%E2%82%AC',
        ];

        yield [
            OutputType::url,
            'mailto:foo?subject={{type::html::https&colon;//example.com/foo?bar=baz&amp;foo=bär€}}',
            'mailto:foo?subject=https%3A%2F%2Fexample.com%2Ffoo%3Fbar%3Dbaz%26foo%3Db%C3%A4r%E2%82%AC',
        ];

        yield [
            OutputType::url,
            '{{type::html::javascript&colon;alert(1)}}',
            'javascript%3Aalert%281%29',
        ];

        yield [
            OutputType::url,
            'mailto:{{type::html::test&#64;example.com}}',
            'mailto:test@example.com',
        ];

        yield [
            OutputType::url,
            'https://trusted.example{{type::html::@evil.example.com/}}',
            'https://trusted.example%40evil.example.com%2F',
        ];

        yield [
            OutputType::js,
            'var foo = "{{type::text::bar"baz}}";',
            'var foo = "bar\u0022baz";',
        ];

        yield [
            OutputType::js,
            'var foo = "{{type::html::<div title="bar">baz</div>}}";',
            'var foo = "\u003Cdiv\u0020title\u003D\u0022bar\u0022\u003Ebaz\u003C\/div\u003E";',
        ];

        yield [
            OutputType::css,
            'color: #{{type::text::BA3BA5}};',
            'color: #BA3BA5;',
        ];

        yield [
            OutputType::css,
            'content: "{{type::html::<div title="bar">baz</div>}}";',
            'content: "\3C div\20 title\3D \22 bar\22 \3E baz\3C \2F div\3E ";',
        ];
    }

    public function testAttributeFlagsPreserveEncodedEmailAddresses(): void
    {
        $parser = $this->getInsertTagParser();
        $parser->addSubscription(new InsertTagSubscription(new LegacyInsertTag(System::getContainer()), '__invoke', 'email_url', null, true, false));
        $parser->addSubscription(new InsertTagSubscription(new LegacyInsertTag(System::getContainer()), '__invoke', 'email', null, true, false));
        $parser->addFlagCallback('attr', new StringUtilFlag(), 'attr');
        $parser->addFlagCallback('urlattr', new StringUtilFlag(), 'urlattr');

        $this->expectUserDeprecationMessage('Since contao/core-bundle 6.0: Using the email_url insert tag to encode the email address is deprecated and will no longer work in Contao 7.');

        $email = '&#105;&#x6E;&#102;&#x6F;&#64;&#x65;&#120;&#x61;&#109;&#x70;&#108;&#x65;&#46;&#x6F;&#114;&#x67;';

        $this->assertSame($email, $parser->replaceInline('{{email_url::info@example.org|attr}}'));
        $this->assertSame($email, $parser->replaceInline('{{email_url::info@example.org|urlattr}}'));

        $this->assertSame(
            '<iframe srcdoc="&lt;a href=&quot;&amp;#109;&amp;#97;&amp;#105;&amp;#108;&amp;#116;&amp;#111;&amp;#58;&amp;lt;script&amp;gt;alert(1)&amp;lt;/script&amp;gt;&quot; class=&quot;email&quot;&gt;&amp;lt;script&amp;gt;alert(1)&amp;lt;/script&amp;gt;&lt;/a&gt;">',
            $parser->replaceInline('<iframe srcdoc="{{email::<script>alert(1)</script>|attr}}">'),
        );
    }

    public function testNestedInsertTags(): void
    {
        $parser = $this->getInsertTagParser();

        HookHelper::registerInsertTagsHook(
            function ($tag, $useCache, $cachedValue, $flags, $tags, $cache, $_rit, $_cnt) {
                $this->assertFalse($useCache);
                $this->assertEmpty($cache);
                $this->assertSame('prefix', $tags[0]);
                $this->assertSame('first::foo|bar|baz', $tags[1]);
                $this->assertSame('middle', $tags[2]);
                $this->assertSame('middle', $tags[4]);
                $this->assertSame('br', $tags[5]); // Might change?
                $this->assertSame('suffix', $tags[6]);
                $this->assertSame(7, $_cnt);

                if ('first::foo' === $tag) {
                    $this->assertSame(0, $_rit);
                    $this->assertSame(['bar', 'baz'], $flags);
                    $this->assertSame('second::a:b::{{br|inner}}|outer', $tags[3]);
                } else {
                    $this->assertSame('second::a:b::<br>', $tag);
                    $this->assertSame(2, $_rit);
                    $this->assertSame(['outer'], $flags);
                    $this->assertSame('second::a:b::<br>|outer', $tags[3]);
                }

                return "[$tag]";
            },
        );

        $result = $parser->replaceInline('prefix{{first::foo|bar|baz}}middle{{second::a:b::{{br|inner}}|outer}}middle{{br}}suffix');
        $this->assertSame('prefix[first::foo]middle[second::a:b::<br>]middle<br>suffix', $result);
    }

    public function testConditionalInsertTag(): void
    {
        $parser = $this->getInsertTagParser();

        HookHelper::registerInsertTagsHook(
            function ($tag, $useCache, $cachedValue, $flags, $tags, $cache, &$_rit) {
                $this->assertSame('conditional', $tag);
                $this->assertSame(0, $_rit);
                $this->assertSame([], $flags);

                $_rit = array_search('conditional_end', $tags, true) - 1;
                $this->assertSame('conditional_end', $tags[$_rit + 1]);

                return '';
            },
        );

        $result = $parser->replaceInline('a{{conditional}}b{{br}}c{{conditional_end}}d');
        $this->assertSame('ad', $result);
    }

    public function testInsertTagInConditionalIflng(): void
    {
        $parser = $this->getInsertTagParser();

        HookHelper::registerInsertTagsHook(
            function (string $tag, $useCache, $cachedValue, $flags) {
                $this->assertSame('tag', $tag);
                $this->assertSame([], $flags);

                return 'TAG';
            },
        );

        $result = $parser->replaceInline('a{{ifnlng::xx}}b{{tag}}c{{ifnlng}}d');
        $this->assertSame('abTAGcd', $result);
    }

    public function testSimpleInsertTagFlag(): void
    {
        $parser = $this->getInsertTagParser();

        HookHelper::registerHook(
            'insertTagFlags',
            function ($flag, $tag, $cachedValue, $flags, $useCache, $tags, $cache, $_rit, $_cnt) {
                $this->assertSame('flag', $flag);
                $this->assertSame('br', $tag);
                $this->assertSame('<br>', $cachedValue);
                $this->assertSame(['flag'], $flags);
                $this->assertFalse($useCache);
                $this->assertSame(['', 'br|flag', ''], $tags);
                $this->assertSame([], $cache);
                $this->assertSame(0, $_rit);
                $this->assertSame(3, $_cnt);

                return '<BR>';
            },
        );

        $result = $parser->replaceInline('foo{{br|flag}}bar');
        $this->assertSame('foo<BR>bar', $result);
    }

    public function testMultipleInsertTagFlags(): void
    {
        $parser = $this->getInsertTagParser();

        HookHelper::registerHook(
            'insertTagFlags',
            function ($flag, $tag, $cachedValue, $flags, $useCache, $tags, $cache, $_rit, $_cnt) {
                $this->assertSame('br', $tag);
                $this->assertFalse($useCache);
                $this->assertSame(['', 'flag' === $flag ? 'br|flag' : 'br|foo|bar', ''], $tags);
                $this->assertSame([], $cache);
                $this->assertSame(3, $_cnt);

                if ('flag' === $flag) {
                    $this->assertSame(['flag'], $flags);
                    $this->assertSame(0, $_rit);
                    $this->assertSame('<br>', $cachedValue);

                    return strtoupper($cachedValue);
                }

                $this->assertSame(['foo', 'bar'], $flags);
                $this->assertSame(0, $_rit);

                if ('foo' === $flag) {
                    $this->assertSame('<br>', $cachedValue);

                    return strtoupper($cachedValue);
                }

                $this->assertSame('<BR>', $cachedValue);
                $this->assertSame('bar', $flag);

                return str_rot13($cachedValue);
            },
        );

        $result = $parser->replaceInline('foo{{br|flag}}bar{{br|foo|bar}}baz');
        $this->assertSame('foo<BR>bar<OE>baz', $result);
    }

    public function testBlockSubscriptionEndTagExists(): void
    {
        $parser = new InsertTagParser($this->createStub(ContaoFramework::class), $this->createStub(LoggerInterface::class), $this->createStub(FragmentHandler::class));
        $parser->addSubscription(new InsertTagSubscription(new LegacyInsertTag(System::getContainer()), '__invoke', 'foo', null, true, false));
        $parser->addBlockSubscription(new InsertTagSubscription(new IfLanguageInsertTag($this->createStub(TranslatorInterface::class)), '__invoke', 'foo_start', 'foo_end', true, false));

        System::getContainer()->set('contao.insert_tag.parser', $parser);
        System::getContainer()->set('contao.routing.page_finder', $this->createStub(PageFinder::class));

        $this->assertTrue($parser->hasInsertTag('foo'));
        $this->assertTrue($parser->hasInsertTag('foo_start'));
        $this->assertTrue($parser->hasInsertTag('foo_end'));
        $this->assertFalse($parser->hasInsertTag('bar'));

        $parser->addBlockSubscription(new InsertTagSubscription(new IfLanguageInsertTag($this->createStub(TranslatorInterface::class)), '__invoke', 'foo_start', 'foo_end_different', true, false));

        $this->assertTrue($parser->hasInsertTag('foo_start'));
        $this->assertFalse($parser->hasInsertTag('foo_end'));
        $this->assertTrue($parser->hasInsertTag('foo_end_different'));
    }

    public function testInfiniteRecursion(): void
    {
        $parser = new InsertTagParser($this->createStub(ContaoFramework::class), $this->createStub(LoggerInterface::class), $this->createStub(FragmentHandler::class));
        $parser->addSubscription(
            new InsertTagSubscription(
                new class($parser) implements InsertTagResolverNestedResolvedInterface {
                    public function __construct(private readonly InsertTagParser $parser)
                    {
                    }

                    public function __invoke(ResolvedInsertTag $insertTag): InsertTagResult
                    {
                        return new InsertTagResult($this->parser->replaceInline($insertTag->serialize()));
                    }
                },
                '__invoke',
                'recursion',
                null,
                true,
                false,
            ),
        );

        $this->expectException(RecursionException::class);
        $this->expectExceptionMessage('Maximum insert tag nesting level of 64 reached. Trace: {{recursion}} -> {{recursion}} -> ... (repeats)');

        $parser->replaceInline('{{recursion}}');
    }

    public function testInfiniteRecursionParameter(): void
    {
        $parser = new InsertTagParser($this->createStub(ContaoFramework::class), $this->createStub(LoggerInterface::class), $this->createStub(FragmentHandler::class));
        $parser->addSubscription(
            new InsertTagSubscription(
                new class($parser) implements InsertTagResolverNestedResolvedInterface {
                    public function __construct(private readonly InsertTagParser $parser)
                    {
                    }

                    public function __invoke(ResolvedInsertTag $insertTag): InsertTagResult
                    {
                        return new InsertTagResult($this->parser->replaceInline($insertTag->serialize()));
                    }
                },
                '__invoke',
                'recursion',
                null,
                true,
                false,
            ),
        );

        $this->expectException(RecursionException::class);
        $this->expectExceptionMessage('Maximum insert tag nesting level of 64 reached. Trace: {{recursion}} -> {{recursion}} -> ... (repeats)');

        $parser->replaceInline('{{recursion::{{recursion}}}}');
    }

    public function testInfiniteMutualRecursion(): void
    {
        $parser = new InsertTagParser(
            $this->createStub(ContaoFramework::class),
            $this->createStub(LoggerInterface::class),
            $this->createStub(FragmentHandler::class),
        );

        $parser->addSubscription(
            new InsertTagSubscription(
                new class($parser) implements InsertTagResolverNestedResolvedInterface {
                    public function __construct(private readonly InsertTagParser $parser)
                    {
                    }

                    public function __invoke(ResolvedInsertTag $insertTag): InsertTagResult
                    {
                        return new InsertTagResult($this->parser->replaceInline('{{bar}}'));
                    }
                },
                '__invoke',
                'foo',
                null,
                true,
                false,
            ),
        );

        $parser->addSubscription(
            new InsertTagSubscription(
                new class($parser) implements InsertTagResolverNestedResolvedInterface {
                    public function __construct(private readonly InsertTagParser $parser)
                    {
                    }

                    public function __invoke(ResolvedInsertTag $insertTag): InsertTagResult
                    {
                        return new InsertTagResult($this->parser->replaceInline('{{foo}}'));
                    }
                },
                '__invoke',
                'bar',
                null,
                true,
                false,
            ),
        );

        $this->expectException(RecursionException::class);
        $this->expectExceptionMessage('Maximum insert tag nesting level of 64 reached. Trace: {{foo}} -> {{bar}} -> {{foo}} -> ... (repeats)');

        $parser->replaceInline('{{foo}}');
    }

    private function getInsertTagParser(): InsertTagParser
    {
        $parser = new InsertTagParser($this->createStub(ContaoFramework::class), $this->createStub(LoggerInterface::class), $this->createStub(FragmentHandler::class));
        $parser->addSubscription(new InsertTagSubscription(new LegacyInsertTag(System::getContainer()), '__invoke', 'br', null, true, false));
        $parser->addBlockSubscription(new InsertTagSubscription(new IfLanguageInsertTag($this->createStub(TranslatorInterface::class)), '__invoke', 'ifnlng', 'ifnlng', true, false));

        System::getContainer()->set('contao.insert_tag.parser', $parser);
        System::getContainer()->set('contao.routing.page_finder', $this->createStub(PageFinder::class));

        return $parser;
    }
}
