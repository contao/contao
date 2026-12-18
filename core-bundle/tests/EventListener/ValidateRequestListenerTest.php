<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\EventListener;

use Contao\CoreBundle\EventListener\ValidateRequestListener;
use Contao\CoreBundle\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;

class ValidateRequestListenerTest extends TestCase
{
    #[DataProvider('getUnsafePaths')]
    public function testRejectsAmbiguousPaths(string $path, string $method, string $scope): void
    {
        $request = new Request(
            attributes: ['_scope' => $scope],
            server: [
                'REQUEST_URI' => $path,
                'REQUEST_METHOD' => $method,
                'SCRIPT_NAME' => '/index.php',
                'SCRIPT_FILENAME' => '/var/www/index.php',
            ],
        );

        $event = new RequestEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST);

        $this->expectException(BadRequestHttpException::class);

        (new ValidateRequestListener($this->mockScopeMatcher()))($event);
    }

    public static function getUnsafePaths(): iterable
    {
        foreach (['//', '//evil.example.com/?token=secret', '///evil.example.com/', '/\\evil.example.com/', '/index.php//evil.example.com/', '/index.php/\\evil.example.com/', 'evil.example.com'] as $path) {
            foreach (['GET', 'POST'] as $method) {
                foreach (['frontend', 'backend'] as $scope) {
                    yield [$path, $method, $scope];
                }
            }
        }
    }

    public function testAllowsErrorRenderingSubrequests(): void
    {
        $request = new Request(attributes: ['_scope' => 'frontend'], server: ['REQUEST_URI' => '//evil.example.com/']);
        $event = new RequestEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::SUB_REQUEST);

        (new ValidateRequestListener($this->mockScopeMatcher()))($event);

        $this->assertFalse($event->hasResponse());
    }

    #[DataProvider('getNonContaoScopes')]
    public function testIgnoresNonContaoRequests(string|null $scope): void
    {
        $request = new Request(attributes: ['_scope' => $scope], server: ['REQUEST_URI' => '//evil.example.com/']);
        $event = new RequestEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST);

        (new ValidateRequestListener($this->mockScopeMatcher()))($event);

        $this->assertFalse($event->hasResponse());
    }

    public static function getNonContaoScopes(): iterable
    {
        yield [null];
        yield ['api'];
    }

    #[DataProvider('getSafePaths')]
    public function testPreservesUnambiguousPaths(string $path): void
    {
        $request = Request::create('https://victim.example.com'.$path);
        $request->attributes->set('_scope', 'frontend');

        $event = new RequestEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST);

        (new ValidateRequestListener($this->mockScopeMatcher()))($event);

        $this->assertSame($path ?: '/', $request->getRequestUri());
        $this->assertFalse($event->hasResponse());
    }

    public static function getSafePaths(): iterable
    {
        yield ['/'];
        yield ['/page?next=//example.com/'];
        yield ['/path//file'];
        yield ['/%2Fexample.com/'];
        yield ['/index.php/page'];
        yield [''];
    }
}
