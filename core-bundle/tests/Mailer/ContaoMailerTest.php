<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Mailer;

use Contao\Config;
use Contao\CoreBundle\Mailer\AvailableTransports;
use Contao\CoreBundle\Mailer\ContaoMailer;
use Contao\CoreBundle\Mailer\InlineImageEmbedder;
use Contao\CoreBundle\Mailer\TransportConfig;
use Contao\CoreBundle\Tests\TestCase;
use Contao\PageModel;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Header\Headers;
use Symfony\Component\Mime\Header\UnstructuredHeader;

class ContaoMailerTest extends TestCase
{
    public function testSetsTransportForRequest(): void
    {
        $pageModel = $this->createClassWithPropertiesStub(PageModel::class);
        $pageModel->mailerTransport = 'foobar';

        $request = new Request();
        $request->attributes->set('pageModel', $pageModel);

        $requestStack = new RequestStack([$request]);

        $transport = $this->createStub(TransportInterface::class);
        $mailer = new Mailer($transport);

        $availableTransports = new AvailableTransports();
        $availableTransports->addTransport(new TransportConfig('foobar', 'Lorem Ipsum <lorem@example.com>'));

        $email = new Email();

        $contaoMailer = new ContaoMailer($mailer, $availableTransports, $requestStack, $this->createContaoFrameworkStub(), $this->getInlineImageEmbedder());
        $contaoMailer->send($email);

        $this->assertTrue($email->getHeaders()->has('X-Transport'));
        $this->assertSame('foobar', $email->getHeaders()->get('X-Transport')->getBodyAsString());
    }

    public function testSetsFrom(): void
    {
        $transport = $this->createStub(TransportInterface::class);
        $mailer = new Mailer($transport);

        $email = new Email();
        $email->from('Foo Bar <foobar@example.com>');

        $contaoMailer = new ContaoMailer($mailer, new AvailableTransports(), new RequestStack(), $this->createContaoFrameworkStub(), $this->getInlineImageEmbedder(), 'Override From <override@example.com>');
        $contaoMailer->send($email);

        $from = $email->getFrom();

        $this->assertCount(1, $from);
        $this->assertSame('Override From', $from[0]->getName());
        $this->assertSame('override@example.com', $from[0]->getAddress());
        $this->assertNull($email->getReturnPath());
        $this->assertNull($email->getSender());
    }

    public function testSetsFromForTransport(): void
    {
        $transport = $this->createStub(TransportInterface::class);
        $mailer = new Mailer($transport);

        $availableTransports = new AvailableTransports();
        $availableTransports->addTransport(new TransportConfig('foobar', 'Lorem Ipsum <lorem@example.com>'));

        $email = new Email(new Headers(new UnstructuredHeader('X-Transport', 'foobar')));
        $email->from('Foo Bar <foobar@example.com>');

        $contaoMailer = new ContaoMailer($mailer, $availableTransports, new RequestStack(), $this->createContaoFrameworkStub(), $this->getInlineImageEmbedder(), 'Override From <override@example.com>');
        $contaoMailer->send($email);

        $from = $email->getFrom();

        $this->assertCount(1, $from);
        $this->assertSame('Lorem Ipsum', $from[0]->getName());
        $this->assertSame('lorem@example.com', $from[0]->getAddress());
        $this->assertNull($email->getReturnPath());
        $this->assertNull($email->getSender());
    }

    public function testSetsFromReturnPathAndSenderForTransport(): void
    {
        $transport = $this->createStub(TransportInterface::class);
        $mailer = new Mailer($transport);

        $availableTransports = new AvailableTransports();
        $availableTransports->addTransport(new TransportConfig('foobar', 'Lorem Ipsum <lorem@example.com>'));

        $email = new Email(new Headers(new UnstructuredHeader('X-Transport', 'foobar')));
        $email->from('Foo Bar <foobar@example.com>');
        $email->returnPath('return-path@example.com');
        $email->sender('sender@example.com');

        $contaoMailer = new ContaoMailer($mailer, $availableTransports, new RequestStack(), $this->createContaoFrameworkStub(), $this->getInlineImageEmbedder());
        $contaoMailer->send($email);

        $from = $email->getFrom();

        $this->assertCount(1, $from);
        $this->assertSame('Lorem Ipsum', $from[0]->getName());
        $this->assertSame('lorem@example.com', $from[0]->getAddress());
        $this->assertSame('lorem@example.com', $email->getReturnPath()->getAddress());
        $this->assertSame('lorem@example.com', $email->getSender()->getAddress());
    }

    public function testLeavesEnvelopeUntouched(): void
    {
        $transport = $this->createStub(TransportInterface::class);
        $mailer = new Mailer($transport);

        $availableTransports = new AvailableTransports();
        $availableTransports->addTransport(new TransportConfig('foobar', 'Lorem Ipsum <lorem@example.com>'));

        $email = new Email(new Headers(new UnstructuredHeader('X-Transport', 'foobar')));
        $envelope = new Envelope(Address::create('envelope-sender@example.com'), [Address::create('envelope-recipient@example.com')]);

        $contaoMailer = new ContaoMailer($mailer, $availableTransports, new RequestStack(), $this->createContaoFrameworkStub(), $this->getInlineImageEmbedder());
        $contaoMailer->send($email, $envelope);

        $this->assertSame('envelope-sender@example.com', $envelope->getSender()->getAddress());
    }

    public function testSetsTheAdminEmailOfThePageAsDefaultFrom(): void
    {
        $pageModel = $this->createClassWithPropertiesStub(PageModel::class);
        $pageModel->adminEmail = 'Lorem Ipsum <lorem@example.com>';

        $request = new Request();
        $request->attributes->set('pageModel', $pageModel);

        $email = new Email()->to('foo@example.com')->text('foo');

        $this->getContaoMailer(new RequestStack([$request]))->send($email);

        $from = $email->getFrom();

        $this->assertCount(1, $from);
        $this->assertSame('Lorem Ipsum', $from[0]->getName());
        $this->assertSame('lorem@example.com', $from[0]->getAddress());
    }

    public function testFallsBackToTheAdminEmailOfTheConfiguration(): void
    {
        $config = $this->createAdapterStub(['get']);
        $config
            ->method('get')
            ->willReturn('Lorem Ipsum <lorem@example.com>')
        ;

        $email = new Email()->to('foo@example.com')->text('foo');

        $this->getContaoMailer(new RequestStack(), [Config::class => $config])->send($email);

        $from = $email->getFrom();

        $this->assertCount(1, $from);
        $this->assertSame('Lorem Ipsum', $from[0]->getName());
        $this->assertSame('lorem@example.com', $from[0]->getAddress());
    }

    public function testDoesNotSetADefaultFromIfNoAdminEmailHasBeenSet(): void
    {
        $config = $this->createAdapterStub(['get']);
        $config
            ->method('get')
            ->willReturn('')
        ;

        $email = new Email()->to('foo@example.com')->text('foo');

        $this->getContaoMailer(new RequestStack(), [Config::class => $config])->send($email);

        $this->assertSame([], $email->getFrom());
    }

    public function testDoesNotOverrideAnExistingFrom(): void
    {
        $config = $this->createAdapterStub(['get']);
        $config
            ->method('get')
            ->willReturn('Lorem Ipsum <lorem@example.com>')
        ;

        $email = new Email()->to('foo@example.com')->text('foo')->from('Foo <foo@example.com>');

        $this->getContaoMailer(new RequestStack(), [Config::class => $config])->send($email);

        $this->assertSame('foo@example.com', $email->getFrom()[0]->getAddress());
    }

    public function testDoesNotSetADefaultFromIfASenderIsGiven(): void
    {
        $email = new Email()->to('foo@example.com')->text('foo')->sender('sender@example.com');

        $this->getContaoMailer(new RequestStack())->send($email);

        $this->assertSame([], $email->getFrom());
        $this->assertSame('sender@example.com', $email->getSender()->getAddress());
    }

    public function testEmbedsImagesIfTheHeaderIsSet(): void
    {
        $request = Request::create('https://example.com/');

        $email = new Email()->to('foo@example.com')->from('bar@example.com')->html('<p><img src="https://example.com/images/dummy.jpg"></p>');
        $email->getHeaders()->addTextHeader(ContaoMailer::EMBED_IMAGES_HEADER, '1');

        $this->getContaoMailer(new RequestStack([$request]), [], $this->getInlineImageEmbedder())->send($email);

        $this->assertStringContainsString('src="cid:images/dummy.jpg"', $email->getHtmlBody());
        $this->assertCount(1, $email->getAttachments());
        $this->assertFalse($email->getHeaders()->has(ContaoMailer::EMBED_IMAGES_HEADER));
    }

    public function testDoesNotEmbedImagesIfTheHeaderIsNotSet(): void
    {
        $email = new Email()->to('foo@example.com')->from('bar@example.com')->html('<p><img src="images/dummy.jpg"></p>');

        $this->getContaoMailer(new RequestStack(), [], $this->getInlineImageEmbedder())->send($email);

        $this->assertSame('<p><img src="images/dummy.jpg"></p>', $email->getHtmlBody());
        $this->assertCount(0, $email->getAttachments());
    }

    public function testRemovesTheEmbedImagesHeaderWithoutAnEmbedder(): void
    {
        $email = new Email()->to('foo@example.com')->from('bar@example.com')->html('<p><img src="images/dummy.jpg"></p>');
        $email->getHeaders()->addTextHeader(ContaoMailer::EMBED_IMAGES_HEADER, '1');

        $this->getContaoMailer(new RequestStack())->send($email);

        $this->assertSame('<p><img src="images/dummy.jpg"></p>', $email->getHtmlBody());
        $this->assertFalse($email->getHeaders()->has(ContaoMailer::EMBED_IMAGES_HEADER));
    }

    private function getContaoMailer(RequestStack $requestStack, array $adapters = [], InlineImageEmbedder|null $inlineImageEmbedder = null): ContaoMailer
    {
        if (null === $inlineImageEmbedder) {
            $inlineImageEmbedder = $this->getinlineImageEmbedder();
        }

        return new ContaoMailer(
            new Mailer($this->createStub(TransportInterface::class)),
            new AvailableTransports(),
            $requestStack,
            $this->createContaoFrameworkStub($adapters),
            $inlineImageEmbedder,
            null,
        );
    }

    private function getInlineImageEmbedder(): InlineImageEmbedder
    {
        return new InlineImageEmbedder($this->createContaoFrameworkStub(), $this->getFixturesDir());
    }
}
