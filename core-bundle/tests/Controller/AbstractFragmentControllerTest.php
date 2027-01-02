<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Controller;

use Contao\CoreBundle\EventListener\SubrequestCacheSubscriber;
use Contao\CoreBundle\Filesystem\FileDownloadHelper;
use Contao\CoreBundle\Filesystem\FilesystemItem;
use Contao\CoreBundle\Filesystem\PublicUri\ContentDispositionOption;
use Contao\CoreBundle\Filesystem\PublicUri\Options;
use Contao\CoreBundle\Filesystem\Reference\FilesystemReference;
use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;
use Contao\CoreBundle\Fixtures\Controller\FragmentController;
use Contao\CoreBundle\Tests\TestCase;
use Contao\CoreBundle\Twig\Interop\ContextFactory;
use Contao\Model;
use Nyholm\Psr7\Uri;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;
use Twig\Loader\LoaderInterface;

class AbstractFragmentControllerTest extends TestCase
{
    #[TestWith([true, true])]
    #[TestWith([false, true])]
    #[TestWith([false, false])]
    public function testTemporaryAccessUsesTheOriginalViewAsFallback(bool $public, bool $inline): void
    {
        $filesystem = $this->createStub(VirtualFilesystemInterface::class);
        $filesystem
            ->method('generatePublicUri')
            ->willReturn($public ? new Uri('https://example.com/public') : null)
        ;

        $helper = $this->createMock(FileDownloadHelper::class);
        $helper
            ->expects($public ? $this->never() : $this->once())
            ->method('generateUrl')
            ->with(new FilesystemReference($filesystem, 'manual'), $this->anything(), null, $inline ? 'inline' : 'attachment')
            ->willReturn('https://example.com/signed')
        ;

        $container = new Container();
        $container->set('contao.filesystem.file_download_helper', $helper);

        $controller = new FragmentController();
        $controller->setContainer($container);

        $uri = new \ReflectionMethod($controller, 'generatePublicUriWithTemporaryAccess')->invoke(
            $controller,
            $filesystem,
            new FilesystemItem(true, 'manual'),
            [],
            60,
            Options::create()->withSetting(Options::OPTION_CONTENT_DISPOSITION_TYPE, new ContentDispositionOption($inline)),
        );

        $this->assertSame($public ? 'https://example.com/public' : 'https://example.com/signed', (string) $uri);
    }

    public function testCreateAndRenderFragmentTemplate(): void
    {
        $fragmentController = $this->getFragmentController('foo/bar');

        // Create template
        $template = $fragmentController->doCreateTemplate($this->createClassWithPropertiesStub(Model::class));
        $this->assertSame('foo/bar', $template->getName());
        $this->assertEmpty($template->getData());

        // Get response via fragment template
        $template->set('some', 'data');
        $response = $template->getResponse();

        $this->assertSame('rendered foo/bar', $response->getContent());
        $this->assertFalse($response->headers->has('Cache-Control'));
        $this->assertTrue($response->headers->has(SubrequestCacheSubscriber::MERGE_CACHE_HEADER));

        // Get response by calling render
        $response = $fragmentController->doRender(parameters: ['some' => 'data']);

        $this->assertSame('rendered foo/bar', $response->getContent());
        $this->assertFalse($response->headers->has('Cache-Control'));
        $this->assertTrue($response->headers->has(SubrequestCacheSubscriber::MERGE_CACHE_HEADER));
    }

    public function testCreateAndRenderModifiedFragmentTemplate(): void
    {
        $twig = $this->createStub(Environment::class);
        $twig
            ->method('render')
            ->willReturnMap([['@Contao/modified/template.html.twig', ['some' => 'data'], 'rendered modified/template']])
        ;

        $fragmentController = $this->getFragmentController('original/template', $twig);

        // Create and modify template
        $template = $fragmentController->doCreateTemplate($this->createClassWithPropertiesStub(Model::class));
        $template->setName('modified/template');
        $template->set('some', 'data');

        // Get response of modified template
        $response = $template->getResponse();

        $this->assertSame('rendered modified/template', $response->getContent());
    }

    public function testRenderUsingPreBuiltResponse(): void
    {
        $preBuiltResponse = new Response();

        $twig = $this->createStub(Environment::class);
        $twig
            ->method('render')
            ->willReturnMap([['@Contao/foo/bar.html.twig', [], 'rendered foo/bar']])
        ;

        $fragmentController = $this->getFragmentController('foo/bar', $twig);

        // GGet original response with rendered content via fragment template
        $template = $fragmentController->doCreateTemplate($this->createClassWithPropertiesStub(Model::class));
        $response = $template->getResponse($preBuiltResponse);

        $this->assertSame($preBuiltResponse, $response);
        $this->assertSame('rendered foo/bar', $response->getContent());
        $this->assertFalse($response->headers->has(SubrequestCacheSubscriber::MERGE_CACHE_HEADER));

        // Get original response with rendered content by calling render
        $response = $fragmentController->doRender(response: $preBuiltResponse);

        $this->assertSame($preBuiltResponse, $response);
        $this->assertSame('rendered foo/bar', $response->getContent());
        $this->assertFalse($response->headers->has(SubrequestCacheSubscriber::MERGE_CACHE_HEADER));
    }

    private function getFragmentController(string $defaultTemplateName, Environment|null $twig = null): object
    {
        $loader = $this->createStub(LoaderInterface::class);
        $loader
            ->method('exists')
            ->willReturnMap([["@Contao/$defaultTemplateName.html.twig", true]])
        ;

        if (!$twig) {
            $twig = $this->createStub(Environment::class);
            $twig
                ->method('render')
                ->willReturnMap([["@Contao/$defaultTemplateName.html.twig", ['some' => 'data'], "rendered $defaultTemplateName"]])
            ;
        }

        $container = new Container();
        $container->set('contao.twig.filesystem_loader', $loader);
        $container->set('contao.twig.interop.context_factory', new ContextFactory($this->mockScopeMatcher()));
        $container->set('twig', $twig);

        $fragmentController = new FragmentController();
        $fragmentController->setContainer($container);
        $fragmentController->setFragmentOptions(['template' => $defaultTemplateName]);

        return $fragmentController;
    }
}
