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

use Contao\Config;
use Contao\CoreBundle\Config\ResourceFinder;
use Contao\CoreBundle\Controller\BackendCsvImportController;
use Contao\CoreBundle\Exception\InternalServerErrorException;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\InsertTag\InsertTagParser;
use Contao\CoreBundle\Routing\ScopeMatcher;
use Contao\CoreBundle\Tests\TestCase;
use Contao\DataContainer;
use Contao\FileUpload;
use Contao\Input;
use Contao\ListWizard;
use Contao\Message;
use Contao\OptionWizard;
use Contao\System;
use Contao\TableWizard;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Fragment\FragmentHandler;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

class BackendCsvImportControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $GLOBALS['BE_FFL'] = ['listWizard' => ListWizard::class, 'tableWizard' => TableWizard::class, 'optionWizard' => OptionWizard::class];

        foreach (['listitems' => 'listWizard', 'tableitems' => 'tableWizard', 'options' => 'optionWizard'] as $field => $type) {
            $GLOBALS['TL_DCA']['tl_content']['fields'][$field] = ['inputType' => $type, 'exclude' => false, 'eval' => ['allowHtml' => true]];
        }

        Config::set('allowedTags', '<b><a>');
        Config::set('allowedAttributes', serialize([['key' => 'a', 'value' => 'href']]));

        $finder = new ResourceFinder($this->getFixturesDir().'/vendor/contao/test-bundle/Resources/contao');

        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker
            ->method('isGranted')
            ->with('contao_dc.tl_content')
            ->willReturn(true)
        ;

        $container = $this->getContainerWithContaoConfiguration();
        $container->set('security.authorization_checker', $authorizationChecker);
        $container->setParameter('contao.sanitizer.allowed_url_protocols', ['http', 'https']);

        $scopeMatcher = $this->createMock(ScopeMatcher::class);
        $scopeMatcher
            ->method('isBackendRequest')
            ->willReturn(true)
        ;
        $container->set('contao.routing.scope_matcher', $scopeMatcher);
        $container->set('session', new Session(new MockArraySessionStorage()));
        $container->set('contao.resource_finder', $finder);
        $container->set('contao.insert_tag.parser', new InsertTagParser($this->mockContaoFramework(), $this->createMock(LoggerInterface::class), $this->createMock(FragmentHandler::class)));

        System::setContainer($container);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TL_DCA'], $GLOBALS['TL_MIME']);

        $this->resetStaticProperties([System::class, Config::class]);

        unset($GLOBALS['BE_FFL'], $GLOBALS['TL_LANG']);

        parent::tearDown();
    }

    public function testRendersTheListWizardMarkup(): void
    {
        $request = Request::create('http://localhost/');
        $request->query->set('key', 'lw');

        $html = $this
            ->getController($request)
            ->importListWizardAction($this->mockDataContainer())
            ->getContent()
        ;

        $expect = <<<'EOF'
            <form id="tl_csv_import_lw">
              <div class="uploader"></div>
            </form>

            EOF;

        $this->assertSame($expect, $html);
    }

    public function testDeniesAccessToAnExcludedField(): void
    {
        $GLOBALS['TL_DCA']['tl_content']['fields']['listitems']['exclude'] = true;

        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker
            ->expects($this->once())
            ->method('isGranted')
            ->with('contao_user.alexf', 'tl_content::listitems')
            ->willReturn(false)
        ;

        System::getContainer()->set('security.authorization_checker', $authorizationChecker);

        $controller = $this->getController();
        $controller->setContainer(System::getContainer());

        $this->expectException(AccessDeniedException::class);

        $controller->importListWizardAction($this->mockDataContainer());
    }

    public function testAllowsAccessToAnExcludedFieldWithPermission(): void
    {
        $GLOBALS['TL_DCA']['tl_content']['fields']['listitems']['exclude'] = true;

        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker
            ->expects($this->once())
            ->method('isGranted')
            ->with('contao_user.alexf', 'tl_content::listitems')
            ->willReturn(true)
        ;

        System::getContainer()->set('security.authorization_checker', $authorizationChecker);

        $controller = $this->getController();
        $controller->setContainer(System::getContainer());

        $this->assertSame(200, $controller->importListWizardAction($this->mockDataContainer())->getStatusCode());
    }

    public function testImportsTheListWizardData(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection
            ->expects($this->atLeastOnce())
            ->method('update')
            ->with('tl_content', ['listitems' => serialize(['foo', 'bar'])], ['id' => 1])
        ;

        $request = Request::create('http://localhost/');
        $request->query->set('key', 'lw');

        $request->request->set('FORM_SUBMIT', 'tl_csv_import_lw');
        $request->request->set('separator', 'comma');

        $request->server->set('REQUEST_URI', 'http://localhost/contao');

        $requestStack = new RequestStack();
        $requestStack->push($request);
        System::getContainer()->set('request_stack', $requestStack);

        $controller = new BackendCsvImportController(
            $this->mockFrameworkWithUploader(),
            $connection,
            $requestStack,
            $this->createMock(TranslatorInterface::class),
            $this->getFixturesDir(),
        );

        $controller->setContainer(System::getContainer());

        $response = $controller->importListWizardAction($this->mockDataContainer());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(302, $response->getStatusCode());
    }

    /**
     * @dataProvider importedInputProvider
     */
    public function testFiltersImportedInput(string $action, string $field, array $eval, array $expected): void
    {
        (new Filesystem())->dumpFile($this->getTempDir().'/unsafe.csv', <<<'CSV'
            <b>safe</b><script>alert(1)</script>,"<a href=""javascript:alert(1)"" onclick=""alert(2)"">link</a>"
            CSV);

        $GLOBALS['TL_DCA']['tl_content']['fields'][$field]['eval'] = $eval;

        $connection = $this->createMock(Connection::class);
        $connection
            ->expects($this->once())
            ->method('update')
            ->with('tl_content', [$field => serialize($expected)], ['id' => 1])
        ;

        $request = Request::create('/contao?key=import', 'POST', ['FORM_SUBMIT' => 'tl_csv_import_import', 'separator' => 'comma']);
        $requestStack = new RequestStack();
        $requestStack->push($request);
        System::getContainer()->set('request_stack', $requestStack);
        $request->request->set($field, 'original');
        $request->attributes->set('_contao_input', ['setPost' => [$field => 'override']]);

        $post = $_POST;

        $controller = new BackendCsvImportController(
            $this->mockFrameworkWithUploader('unsafe.csv'),
            $connection,
            $requestStack,
            $this->createMock(TranslatorInterface::class),
            $this->getTempDir(),
        );
        $controller->setContainer(System::getContainer());
        $controller->$action($this->mockDataContainer());

        $this->assertSame($request, $requestStack->getCurrentRequest());
        $this->assertNull($requestStack->getParentRequest());
        $this->assertSame('original', $request->request->get($field));
        $this->assertSame('override', Input::postUnsafeRaw($field));
        $this->assertSame($post, $_POST);
    }

    public static function importedInputProvider(): iterable
    {
        $safe = ['<b>safe</b>&#60;script&#62;alert(1)&#60;/script&#62;', '<a href="javascript%3Aalert(1)">link</a>'];
        $encoded = ['&#60;b&#62;safe&#60;/b&#62;&#60;script&#62;alert&#40;1&#41;&#60;/script&#62;', '&#60;a href&#61;&#34;javascript:alert&#40;1&#41;&#34; onclick&#61;&#34;alert&#40;2&#41;&#34;&#62;link&#60;/a&#62;'];

        yield 'list HTML' => ['importListWizardAction', 'listitems', ['allowHtml' => true], $safe];
        yield 'table HTML' => ['importTableWizardAction', 'tableitems', ['allowHtml' => true], [$safe]];
        yield 'option HTML' => ['importOptionWizardAction', 'options', ['allowHtml' => true, 'basicEntities' => true], [['value' => $safe[0], 'label' => $safe[1], 'default' => '', 'group' => '']]];
        yield 'list text' => ['importListWizardAction', 'listitems', [], $encoded];
        yield 'table text' => ['importTableWizardAction', 'tableitems', [], [$encoded]];
        yield 'decode entities' => ['importListWizardAction', 'listitems', ['decodeEntities' => true], ['&#60;b>safe&#60;/b>&#60;script>alert(1)&#60;/script>', '&#60;a href="javascript:alert(1)" onclick="alert(2)">link&#60;/a>']];
        yield 'preserve tags' => ['importListWizardAction', 'listitems', ['preserveTags' => true], ['<b>safe</b><script>alert(1)</script>', '<a href="javascript:alert(1)" onclick="alert(2)">link</a>']];
        yield 'raw request data' => ['importListWizardAction', 'listitems', ['useRawRequestData' => true, 'allowHtml' => true, 'preserveTags' => true], ['<b>safe</b><script>alert(1)</script>', '<a href="javascript:alert(1)" onclick="alert(2)">link</a>']];
    }

    public function testDoesNotSaveInvalidWidgetInput(): void
    {
        $GLOBALS['TL_DCA']['tl_content']['fields']['listitems']['eval']['maxlength'] = 1;
        $GLOBALS['TL_LANG']['ERR']['maxlength'] = '%s is too long (maximum %s).';

        $connection = $this->createMock(Connection::class);
        $connection
            ->expects($this->never())
            ->method('update')
        ;

        $request = Request::create('/contao?key=lw', 'POST', ['FORM_SUBMIT' => 'tl_csv_import_lw', 'separator' => 'comma']);
        $requestStack = new RequestStack();
        $requestStack->push($request);
        System::getContainer()->set('request_stack', $requestStack);

        $controller = new BackendCsvImportController(
            $this->mockFramework(['files/data/data.csv'], true),
            $connection,
            $requestStack,
            $this->createMock(TranslatorInterface::class),
            $this->getFixturesDir(),
        );

        $response = $controller->importListWizardAction($this->mockDataContainer());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame($request->getUri(), $response->getTargetUrl());
        $this->assertSame($request, $requestStack->getCurrentRequest());
        $this->assertNull($requestStack->getParentRequest());
    }

    public function testRendersTheTableWizardMarkup(): void
    {
        $request = Request::create('http://localhost/');
        $request->query->set('key', 'tw');

        $html = $this
            ->getController($request)
            ->importTableWizardAction($this->mockDataContainer())
            ->getContent()
        ;

        $expect = <<<'EOF'
            <form id="tl_csv_import_tw">
              <div class="uploader"></div>
            </form>

            EOF;

        $this->assertSame($expect, $html);
    }

    public function testImportsTheTableWizardData(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection
            ->expects($this->atLeastOnce())
            ->method('update')
            ->with('tl_content', ['tableitems' => serialize([['foo', 'bar']])], ['id' => 1])
        ;

        $request = Request::create('http://localhost/');
        $request->query->set('key', 'tw');

        $request->request->set('FORM_SUBMIT', 'tl_csv_import_tw');
        $request->request->set('separator', 'comma');

        $request->server->set('REQUEST_URI', 'http://localhost/contao');

        $requestStack = new RequestStack();
        $requestStack->push($request);
        System::getContainer()->set('request_stack', $requestStack);

        $controller = new BackendCsvImportController(
            $this->mockFrameworkWithUploader(),
            $connection,
            $requestStack,
            $this->createMock(TranslatorInterface::class),
            $this->getFixturesDir(),
        );

        $controller->setContainer(System::getContainer());

        $response = $controller->importTableWizardAction($this->mockDataContainer());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(302, $response->getStatusCode());
    }

    public function testRendersTheOptionWizardMarkup(): void
    {
        $request = Request::create('http://localhost/');
        $request->query->set('key', 'ow');

        $html = $this
            ->getController($request)
            ->importOptionWizardAction($this->mockDataContainer())
            ->getContent()
        ;

        $expect = <<<'EOF'
            <form id="tl_csv_import_ow">
              <div class="uploader"></div>
            </form>

            EOF;

        $this->assertSame($expect, $html);
    }

    public function testImportsTheOptionWizardData(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection
            ->expects($this->atLeastOnce())
            ->method('update')
            ->with(
                'tl_content',
                ['options' => serialize([['value' => 'foo', 'label' => 'bar', 'default' => '', 'group' => '']])],
                ['id' => 1],
            )
        ;

        $request = Request::create('http://localhost/');
        $request->query->set('key', 'ow');

        $request->request->set('FORM_SUBMIT', 'tl_csv_import_ow');
        $request->request->set('separator', 'comma');

        $request->server->set('REQUEST_URI', 'http://localhost/contao');

        $requestStack = new RequestStack();
        $requestStack->push($request);
        System::getContainer()->set('request_stack', $requestStack);

        $controller = new BackendCsvImportController(
            $this->mockFrameworkWithUploader(),
            $connection,
            $requestStack,
            $this->createMock(TranslatorInterface::class),
            $this->getFixturesDir(),
        );

        $controller->setContainer(System::getContainer());

        $response = $controller->importOptionWizardAction($this->mockDataContainer());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(302, $response->getStatusCode());
    }

    public function testRedirectsIfThePostDataIsIncomplete(): void
    {
        $connection = $this->createMock(Connection::class);

        $request = Request::create('http://localhost/');
        $request->query->set('key', 'lw');
        $request->request->set('FORM_SUBMIT', 'tl_csv_import_lw');

        $requestStack = new RequestStack();
        $requestStack->push($request);
        System::getContainer()->set('request_stack', $requestStack);

        $translator = $this->createMock(TranslatorInterface::class);
        $translator
            ->method('trans')
            ->willReturnArgument(0)
        ;

        $controller = new BackendCsvImportController(
            $this->mockFramework(['files/data.csv'], true),
            $connection,
            $requestStack,
            $translator,
            $this->getFixturesDir(),
        );

        $response = $controller->importListWizardAction($this->mockDataContainer());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(302, $response->getStatusCode());
    }

    public function testFailsIfThereIsNoRequestObject(): void
    {
        $connection = $this->createMock(Connection::class);

        $controller = new BackendCsvImportController(
            $this->mockFrameworkWithUploader(),
            $connection,
            new RequestStack(),
            $this->createMock(TranslatorInterface::class),
            $this->getFixturesDir(),
        );

        $this->expectException(InternalServerErrorException::class);

        $controller->importListWizardAction($this->mockDataContainer());
    }

    public function testFailsIfThereAreNoFiles(): void
    {
        $connection = $this->createMock(Connection::class);

        $request = Request::create('http://localhost/');
        $request->query->set('key', 'lw');
        $request->request->set('FORM_SUBMIT', 'tl_csv_import_lw');

        $requestStack = new RequestStack();
        $requestStack->push($request);
        System::getContainer()->set('request_stack', $requestStack);

        $translator = $this->createMock(TranslatorInterface::class);
        $translator
            ->method('trans')
            ->willReturnArgument(0)
        ;

        $controller = new BackendCsvImportController(
            $this->mockFramework([], true),
            $connection,
            $requestStack,
            $translator,
            $this->getFixturesDir(),
        );

        $response = $controller->importListWizardAction($this->mockDataContainer());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(302, $response->getStatusCode());
    }

    public function testFailsIfTheFileExtensionIsNotCsv(): void
    {
        $connection = $this->createMock(Connection::class);

        $request = Request::create('http://localhost/');
        $request->query->set('key', 'lw');
        $request->request->set('FORM_SUBMIT', 'tl_csv_import_lw');

        $requestStack = new RequestStack();
        $requestStack->push($request);
        System::getContainer()->set('request_stack', $requestStack);

        $translator = $this->createMock(TranslatorInterface::class);
        $translator
            ->method('trans')
            ->willReturnArgument(0)
        ;

        $controller = new BackendCsvImportController(
            $this->mockFramework(['files/data.jpg'], true),
            $connection,
            $requestStack,
            $translator,
            $this->getFixturesDir(),
        );

        $response = $controller->importListWizardAction($this->mockDataContainer());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(302, $response->getStatusCode());
    }

    private function mockFramework(array $files = [], bool $expectError = false): ContaoFramework&MockObject
    {
        $uploader = $this->createMock(FileUpload::class);
        $uploader
            ->method('uploadTo')
            ->willReturn($files)
        ;

        $adapter = $this->mockAdapter(['addError']);
        $adapter
            ->expects($expectError ? $this->once() : $this->never())
            ->method('addError')
        ;

        $framework = $this->mockContaoFramework([Message::class => $adapter]);
        $framework
            ->method('createInstance')
            ->willReturn($uploader)
        ;

        return $framework;
    }

    private function getController(Request|null $request = null): BackendCsvImportController
    {
        $requestStack = new RequestStack();
        $requestStack->push($request ?: Request::create('http://localhost/'));

        $translator = $this->createMock(TranslatorInterface::class);
        $translator
            ->method('trans')
            ->willReturnArgument(0)
        ;

        return new BackendCsvImportController(
            $this->mockFrameworkWithUploader(),
            $this->createMock(Connection::class),
            $requestStack,
            $translator,
            $this->getFixturesDir(),
        );
    }

    private function mockDataContainer(): DataContainer&MockObject
    {
        $mock = $this->mockClassWithProperties(DataContainer::class);
        $mock->id = 1;
        $mock->table = 'tl_content';

        $mock
            ->method('getCurrentRecord')
            ->willReturn(['id' => 1, 'table' => 'tl_content'])
        ;

        return $mock;
    }

    private function mockFrameworkWithUploader(string $file = 'files/data/data.csv'): ContaoFramework&MockObject
    {
        $uploader = $this->createMock(FileUpload::class);
        $uploader
            ->method('uploadTo')
            ->willReturn([$file])
        ;

        $framework = $this->mockContaoFramework();
        $framework
            ->method('createInstance')
            ->willReturn($uploader)
        ;

        return $framework;
    }
}
