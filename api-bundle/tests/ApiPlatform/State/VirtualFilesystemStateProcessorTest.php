<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\ApiBundle\Tests\ApiPlatform\State;

use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\Validator\Exception\ValidationException;
use Contao\ApiBundle\ApiPlatform\State\VirtualFilesystemStateProcessor;
use Contao\ApiBundle\Dto\VirtualFilesystemItemFactory;
use Contao\ApiBundle\Dto\VirtualFilesystemLocation;
use Contao\ApiBundle\Dto\VirtualFilesystemMove;
use Contao\ApiBundle\Exception\ResourceNotFoundException;
use Contao\ApiBundle\Serializer\SchemaAwareObjectNormalizer;
use Contao\ApiBundle\Serializer\VirtualFilesystemMetadataNormalizationHandler;
use Contao\CoreBundle\Exception\AccessDeniedException;
use Contao\CoreBundle\File\UploadSizeProvider;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsManager;
use Contao\CoreBundle\Filesystem\Dbafs\UnableToResolveUuidException;
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Filesystem\FilesystemItem;
use Contao\CoreBundle\Filesystem\FilesystemPermissionChecker;
use Contao\CoreBundle\Filesystem\InvalidMetadataException;
use Contao\CoreBundle\Filesystem\MountManager;
use Contao\CoreBundle\Filesystem\VirtualFilesystem;
use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;
use Contao\CoreBundle\Filesystem\VirtualFilesystemRegistry;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

final class VirtualFilesystemStateProcessorTest extends TestCase
{
    public function testWritesToTheFilesystemSelectedByTheOperation(): void
    {
        $files = $this->createMock(VirtualFilesystemInterface::class);
        $files
            ->expects($this->once())
            ->method('writeStream')
            ->with('example.txt', $this->anything())
        ;
        $files
            ->method('get')
            ->willReturn(new FilesystemItem(true, 'example.txt', 1, 4, 'text/plain'))
        ;

        $testFilesystem = $this->createMock(VirtualFilesystemInterface::class);
        $testFilesystem
            ->expects($this->once())
            ->method('writeStream')
            ->with('example.txt', $this->anything())
        ;
        $testFilesystem
            ->method('get')
            ->willReturn(new FilesystemItem(true, 'example.txt', 1, 7, 'text/plain'))
        ;

        $normalizer = $this->createObjectNormalizer();

        $registry = new VirtualFilesystemRegistry(
            new ServiceLocator([
                'files' => static fn () => $files,
                'test_files' => static fn () => $testFilesystem,
            ]),
            ['files' => [], 'test_files' => []],
        );

        $processor = new VirtualFilesystemStateProcessor($registry, new RequestStack(), $normalizer, new VirtualFilesystemItemFactory($normalizer), $this->createUploadSizeProvider(1234));
        $request = Request::create('/', 'PUT', content: 'test');

        $this->assertSame(4, $processor->process(null, new Put(extraProperties: ['contao' => ['filesystem' => 'files']]), ['path' => 'example.txt'], ['request' => $request])->fileSize);
        $this->assertSame(7, $processor->process(null, new Put(extraProperties: ['contao' => ['filesystem' => 'test_files']]), ['path' => 'example.txt'], ['request' => $request])->fileSize);
    }

    public function testChecksPermissionsBeforeWritingTheFilesystem(): void
    {
        $mounts = $this->createMock(MountManager::class);
        $mounts
            ->expects($this->never())
            ->method('writeStream')
        ;

        $filesystem = new VirtualFilesystem(
            $mounts,
            $this->createStub(DbafsManager::class),
            'files',
            permissionChecker: new FilesystemPermissionChecker($this->createStub(Security::class), 'files'),
        );

        $normalizer = $this->createObjectNormalizer();
        $processor = new VirtualFilesystemStateProcessor($this->createRegistry($filesystem), new RequestStack(), $normalizer, new VirtualFilesystemItemFactory($normalizer), $this->createUploadSizeProvider(1234));

        $this->expectException(AccessDeniedException::class);

        $processor->process(null, new Put(extraProperties: ['contao' => ['filesystem' => 'files']]), ['path' => 'example.txt'], ['request' => Request::create('/', 'PUT', content: 'test')]);
    }

    public function testUploadsTheRequestBody(): void
    {
        $item = new FilesystemItem(true, 'documents/example.txt', 123, 7, 'text/plain');

        $storage = $this->createMock(VirtualFilesystemInterface::class);
        $storage
            ->expects($this->once())
            ->method('writeStream')
            ->with(
                'documents/example.txt',
                $this->callback(static fn ($stream): bool => \is_resource($stream) && 'content' === stream_get_contents($stream)),
            )
        ;
        $storage
            ->expects($this->once())
            ->method('get')
            ->with('documents/example.txt')
            ->willReturn($item)
        ;

        $processor = $this->createProcessor($storage);
        $result = $processor->process(null, new Put(extraProperties: ['contao' => ['filesystem' => 'files']]), ['path' => 'documents/example.txt'], ['request' => Request::create('/', 'PUT', content: 'content')]);

        $this->assertSame('documents/example.txt', $result->path);
    }

    public function testRejectsUploadsLargerThanTheConfiguredMaximum(): void
    {
        $storage = $this->createMock(VirtualFilesystemInterface::class);
        $storage
            ->expects($this->once())
            ->method('writeStream')
            ->willReturnCallback(
                static function (string $location, $contents): void {
                    stream_get_contents($contents);
                },
            )
        ;

        $processor = $this->createProcessor($storage, 3);

        try {
            $processor->process(null, new Put(extraProperties: ['contao' => ['filesystem' => 'files']]), ['path' => 'example.txt'], ['request' => Request::create('/', 'PUT', content: 'four')]);

            $this->fail('The oversized upload was not rejected.');
        } catch (HttpException $exception) {
            $this->assertSame(413, $exception->getStatusCode());
            $this->assertSame('The upload exceeds the maximum size of 3 bytes.', $exception->getMessage());
        }
    }

    public function testUploadsTheRequestBodyByUuid(): void
    {
        $uuid = Uuid::fromString('171bb68d-0094-4f6c-88f5-9b83c0d01521');
        $item = new FilesystemItem(true, 'documents/example.txt', 123, 7, 'text/plain');

        $storage = $this->createMock(VirtualFilesystemInterface::class);
        $storage
            ->expects($this->once())
            ->method('writeStream')
            ->with(
                $uuid,
                $this->callback(static fn ($stream): bool => \is_resource($stream) && 'content' === stream_get_contents($stream)),
            )
        ;
        $storage
            ->expects($this->once())
            ->method('get')
            ->with($uuid)
            ->willReturn($item)
        ;

        $processor = $this->createProcessor($storage);
        $result = $processor->process(null, new Put(extraProperties: ['contao' => ['filesystem' => 'files']]), ['uuid' => $uuid->toRfc4122()], ['request' => Request::create('/', 'PUT', content: 'content')]);

        $this->assertSame('documents/example.txt', $result->path);
    }

    public function testMovesTheItem(): void
    {
        $item = new FilesystemItem(true, 'archive/example.txt', 123, 7, 'text/plain');

        $storage = $this->createMock(VirtualFilesystemInterface::class);
        $storage
            ->expects($this->once())
            ->method('move')
            ->with('documents/example.txt', 'archive/example.txt')
        ;
        $storage
            ->expects($this->once())
            ->method('get')
            ->with('archive/example.txt')
            ->willReturn($item)
        ;

        $processor = $this->createProcessor($storage);
        $result = $processor->process(new VirtualFilesystemMove(new VirtualFilesystemLocation(path: 'documents/example.txt'), new VirtualFilesystemLocation(path: 'archive/example.txt')), new Post(extraProperties: ['contao' => ['filesystem' => 'files']]));

        $this->assertSame('archive/example.txt', $result->path);
    }

    public function testMovesTheItemByUuid(): void
    {
        $sourceUuid = Uuid::fromString('171bb68d-0094-4f6c-88f5-9b83c0d01521');
        $destinationUuid = Uuid::fromString('26f19570-3e8e-4f03-9cf8-abc2a9bb6e0d');
        $item = new FilesystemItem(true, 'archive/example.txt', 123, 7, 'text/plain');

        $storage = $this->createMock(VirtualFilesystemInterface::class);
        $storage
            ->expects($this->once())
            ->method('resolveUuid')
            ->with($destinationUuid)
            ->willReturn('archive/example.txt')
        ;
        $storage
            ->expects($this->once())
            ->method('move')
            ->with($sourceUuid, 'archive/example.txt')
        ;
        $storage
            ->expects($this->once())
            ->method('get')
            ->with('archive/example.txt')
            ->willReturn($item)
        ;

        $processor = $this->createProcessor($storage);
        $result = $processor->process(new VirtualFilesystemMove(new VirtualFilesystemLocation(uuid: $sourceUuid->toRfc4122()), new VirtualFilesystemLocation(uuid: $destinationUuid->toRfc4122())), new Post(extraProperties: ['contao' => ['filesystem' => 'files']]));

        $this->assertSame('archive/example.txt', $result->path);
    }

    public function testReturnsNotFoundForAnUnresolvedUuid(): void
    {
        $uuid = Uuid::fromString('171bb68d-0094-4f6c-88f5-9b83c0d01521');

        $storage = $this->createMock(VirtualFilesystemInterface::class);
        $storage
            ->expects($this->once())
            ->method('writeStream')
            ->with($uuid)
            ->willThrowException(new UnableToResolveUuidException($uuid))
        ;

        $processor = $this->createProcessor($storage);

        $this->expectException(ResourceNotFoundException::class);

        $processor->process(null, new Put(extraProperties: ['contao' => ['filesystem' => 'files']]), ['uuid' => $uuid->toRfc4122()], ['request' => Request::create('/', 'PUT', content: 'content')]);
    }

    public function testUpdatesLocalizedMetadataWithoutLosingOtherMetadata(): void
    {
        $extra = new ExtraMetadata(['custom' => 'kept'])->withTranslations([
            'en' => ['title' => 'Old title', 'alt' => 'Old alt'],
            'de' => ['title' => 'Deutscher Titel'],
        ]);

        $storage = $this->createMetadataStorage('images/example.jpg', $extra);

        $processor = $this->createProcessor($storage);

        $result = $processor->process(
            null,
            $this->createMetadataOperation(),
            context: ['request' => Request::create('/', 'POST', content: '{"path":"images/example.jpg","data":{"localized":{"en":{"title":"New title"}}}}')],
        );

        $this->assertSame(['en' => ['title' => 'New title']], $result->metadata['localized']);
        $this->assertSame('kept', $result->metadata['custom']);
    }

    public function testReplacingTranslationsPreservesFieldsHiddenFromTheApi(): void
    {
        $metadata = new ExtraMetadata()->withTranslations([
            'en' => ['location' => new \stdClass(), 'credit' => [new \stdClass()]],
            'fr' => ['credit' => [], 'title' => 'Ancien titre'],
        ]);

        $expected = $metadata->without('title')->withLocalized('alt', 'en', 'Skyline');

        $storage = $this->createMock(VirtualFilesystemInterface::class);
        $storage
            ->method('get')
            ->willReturn(new FilesystemItem(true, 'photo.jpg', 123, 7, 'image/jpeg', $metadata))
        ;
        $storage
            ->expects($this->once())
            ->method('setExtraMetadata')
            ->with('photo.jpg', $expected)
        ;

        $this->createProcessor($storage)->process(
            null,
            $this->createMetadataOperation(),
            context: ['request' => Request::create('/', 'POST', content: '{"path":"photo.jpg","data":{"localized":{"en":{"alt":"Skyline"}}}}')],
        );
    }

    public function testUpdatesMetadataByUuid(): void
    {
        $uuid = Uuid::fromString('171bb68d-0094-4f6c-88f5-9b83c0d01521');

        $storage = $this->createMetadataStorage($uuid);

        $processor = $this->createProcessor($storage);

        $result = $processor->process(
            null,
            $this->createMetadataOperation(),
            context: ['request' => Request::create('/', 'POST', content: \sprintf('{"uuid":"%s","data":{"custom":"value"}}', $uuid->toRfc4122()))],
        );

        $this->assertSame('value', $result->metadata['custom']);
    }

    public function testUpdatesImportantPartAndTextTrackMetadata(): void
    {
        $storage = $this->createMetadataStorage('images/example.jpg');

        $processor = $this->createProcessor($storage);

        $result = $processor->process(
            null,
            $this->createMetadataOperation(),
            context: ['request' => Request::create('/', 'POST', content: '{"path":"images/example.jpg","data":{"importantPart":{"x":0.1,"y":0.2,"width":0.3,"height":0.4},"textTrack":{"sourceLanguage":"de","type":"captions"}}}')],
        );

        $this->assertSame(
            [
                'importantPart' => ['x' => 0.1, 'y' => 0.2, 'width' => 0.3, 'height' => 0.4],
                'textTrack' => ['sourceLanguage' => 'de', 'type' => 'captions'],
            ],
            $result->metadata,
        );
    }

    public function testRejectsInvalidLocalizedMetadata(): void
    {
        $storage = $this->createMock(VirtualFilesystemInterface::class);
        $storage
            ->expects($this->never())
            ->method('setExtraMetadata')
        ;

        $processor = $this->createProcessor($storage);

        $this->expectException(BadRequestHttpException::class);

        $processor->process(
            null,
            $this->createMetadataOperation(),
            context: ['request' => Request::create('/', 'POST', content: '{"path":"images/example.jpg","data":{"uuid":"changed"}}')],
        );
    }

    public function testReportsMetadataViolationsFromTheFilesystem(): void
    {
        $violations = new ConstraintViolationList([
            new ConstraintViolation('Invalid license URL.', null, [], null, '[license][en]', 'javascript:alert(1)'),
            new ConstraintViolation('Title too long.', null, [], null, '[title][de]', str_repeat('x', 256)),
        ]);

        $metadata = new ExtraMetadata()->withTranslations([
            'en' => ['license' => 'javascript:alert(1)'],
            'de' => ['title' => str_repeat('x', 256)],
        ]);

        $error = new InvalidMetadataException($metadata, $violations);

        $storage = $this->createMock(VirtualFilesystemInterface::class);
        $storage
            ->expects($this->once())
            ->method('get')
            ->willReturn(new FilesystemItem(true, 'image.jpg'))
        ;
        $storage
            ->expects($this->once())
            ->method('setExtraMetadata')
            ->with('image.jpg', $metadata)
            ->willThrowException($error)
        ;

        $body = json_encode(['path' => 'image.jpg', 'data' => ['localized' => $metadata->getTranslations()]], JSON_THROW_ON_ERROR);

        try {
            $this->createProcessor($storage)->process(
                null,
                $this->createMetadataOperation(),
                context: ['request' => Request::create('/', 'POST', content: $body)],
            );

            $this->fail('Expected metadata validation to fail.');
        } catch (ValidationException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
            $this->assertSame($violations, $exception->getConstraintViolationList());
            $this->assertSame($error, $exception->getPrevious());
        }
    }

    public function testPropagatesMetadataPermissionDenials(): void
    {
        $storage = $this->createStub(VirtualFilesystemInterface::class);
        $storage
            ->method('get')
            ->willReturn(new FilesystemItem(true, 'image.jpg'))
        ;
        $storage
            ->method('setExtraMetadata')
            ->willThrowException(new AccessDeniedException())
        ;

        $this->expectException(AccessDeniedException::class);

        $this->createProcessor($storage)->process(
            null,
            $this->createMetadataOperation(),
            context: ['request' => Request::create('/', 'POST', content: '{"path":"image.jpg","data":{"localized":{"en":{"license":"javascript:alert(1)"}}}}')],
        );
    }

    public function testRejectsMetadataWithoutAPath(): void
    {
        $storage = $this->createMock(VirtualFilesystemInterface::class);
        $storage
            ->expects($this->never())
            ->method('setExtraMetadata')
        ;

        $processor = $this->createProcessor($storage);

        $this->expectException(BadRequestHttpException::class);

        $processor->process(
            null,
            $this->createMetadataOperation(),
            context: ['request' => Request::create('/', 'POST', content: '{"data":{}}')],
        );
    }

    public function testRejectsMetadataUpdatesForMissingFiles(): void
    {
        $storage = $this->createMock(VirtualFilesystemInterface::class);
        $storage
            ->expects($this->once())
            ->method('get')
            ->with('missing.jpg')
            ->willReturn(null)
        ;
        $storage
            ->expects($this->never())
            ->method('setExtraMetadata')
        ;

        $processor = $this->createProcessor($storage);

        $this->expectException(ResourceNotFoundException::class);

        $processor->process(
            null,
            $this->createMetadataOperation(),
            context: ['request' => Request::create('/', 'POST', content: '{"path":"missing.jpg","data":{"localized":{"en":{"title":"New title"}}}}')],
        );
    }

    private function createMetadataStorage(Uuid|string $location, ExtraMetadata $extra = new ExtraMetadata()): MockObject&VirtualFilesystemInterface
    {
        $storage = $this->createMock(VirtualFilesystemInterface::class);
        $storage
            ->expects($this->once())
            ->method('setExtraMetadata')
            ->with($location, $this->isInstanceOf(ExtraMetadata::class))
            ->willReturnCallback(
                static function ($path, ExtraMetadata $metadata) use (&$extra): void {
                    $extra = $metadata;
                },
            )
        ;
        $storage
            ->expects($this->exactly(2))
            ->method('get')
            ->with($location)
            ->willReturnCallback(
                static function () use (&$extra): FilesystemItem {
                    return new FilesystemItem(true, 'images/example.jpg', 123, 7, 'image/jpeg', $extra);
                },
            )
        ;

        return $storage;
    }

    private function createMetadataOperation(): Post
    {
        return new Post(extraProperties: ['contao' => ['filesystem' => 'files', 'operation' => 'metadata']]);
    }

    private function createRegistry(VirtualFilesystemInterface $filesystem): VirtualFilesystemRegistry
    {
        return new VirtualFilesystemRegistry(new ServiceLocator(['files' => static fn () => $filesystem]), ['files' => []]);
    }

    private function createProcessor(VirtualFilesystemInterface $storage, int $maximumUploadSize = 1234): VirtualFilesystemStateProcessor
    {
        $normalizer = $this->createObjectNormalizer();

        return new VirtualFilesystemStateProcessor($this->createRegistry($storage), new RequestStack(), $normalizer, new VirtualFilesystemItemFactory($normalizer), $this->createUploadSizeProvider($maximumUploadSize));
    }

    private function createUploadSizeProvider(int $maximumUploadSize): UploadSizeProvider
    {
        return new UploadSizeProvider($maximumUploadSize, $maximumUploadSize);
    }

    private function createObjectNormalizer(): SchemaAwareObjectNormalizer
    {
        return new SchemaAwareObjectNormalizer(new Validator(), [new VirtualFilesystemMetadataNormalizationHandler()]);
    }
}
