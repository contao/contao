<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Functional;

use Contao\CoreBundle\File\LocalizedValue;
use Contao\CoreBundle\Filesystem\CompositeMetadataValidator;
use Contao\CoreBundle\Filesystem\Dbafs\Dbafs;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsManager;
use Contao\CoreBundle\Filesystem\Dbafs\Hashing\HashGenerator;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\Localized;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataField;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataMapperInterface;
use Contao\CoreBundle\Filesystem\Dbafs\StoreDbafsMetadataEvent;
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;
use Contao\CoreBundle\Filesystem\VirtualFilesystemRegistry;
use Contao\System;
use Contao\TestCase\FunctionalTestCase;
use Doctrine\DBAL\Connection;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Uuid;

class MetadataMapperTest extends FunctionalTestCase
{
    private Connection $connection;

    private EventDispatcherInterface $dispatcher;

    protected function setUp(): void
    {
        parent::setUp();

        $container = self::createClient()->getContainer();
        System::setContainer($container);

        $this->connection = $container->get('database_connection');
        $this->dispatcher = $container->get('event_dispatcher');

        self::resetDatabaseSchema();

        $this->connection->executeStatement(
            <<<'SQL'
                CREATE TABLE tl_photos (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    uuid BINARY(16) NOT NULL,
                    path VARCHAR(255) NOT NULL,
                    type VARCHAR(16) NOT NULL,
                    name VARCHAR(255),
                    extension VARCHAR(16),
                    tstamp INT,
                    lastModified INT,
                    found INT,
                    location_lat DOUBLE,
                    location_long DOUBLE,
                    credit TEXT
                )
                SQL,
        );

        $this->connection->insert('tl_photos', ['uuid' => Uuid::v4()->toBinary(), 'path' => 'a.jpg', 'type' => 'file']);
    }

    protected function tearDown(): void
    {
        $this->connection->executeStatement('DROP TABLE tl_photos');

        parent::tearDown();
    }

    public function testLegacyListenersCanOnlyWriteUnclaimedColumnsOnCustomTables(): void
    {
        $this->expectUserDeprecationMessageMatches('/6.1.*StoreDbafsMetadataEvent.*deprecated.*toDatabase/');

        $this->dispatcher->addListener(
            StoreDbafsMetadataEvent::class,
            static function (StoreDbafsMetadataEvent $event): void {
                $event->set('name', 'overwritten');
                $event->set('found', 1);
                $event->set('extension', $event->getExtraMetadata()->get('author'));
                $event->set('path', 'invalid');
            },
        );

        $mapper = $this->createStub(MetadataMapperInterface::class);
        $mapper
            ->method('getFields')
            ->willReturn([new MetadataField('author')])
        ;
        $mapper
            ->method('getColumns')
            ->willReturn(['name', 'found', 'tstamp'])
        ;
        $mapper
            ->method('fromDatabase')
            ->willReturn(new ExtraMetadata())
        ;
        $mapper
            ->method('toDatabase')
            ->willReturn(['name' => 'Alice'])
        ;

        $dbafs = $this->createDbafs('tl_photos');
        $dbafs->addMetadataMapper($mapper);

        $changeSet = $dbafs->computeExtraMetadataChangeSet('a.jpg', new ExtraMetadata(['author' => 'Alice']));
        $dbafs->applyExtraMetadataChangeSet('a.jpg', $changeSet);

        $this->assertSame(['Alice', 'Alice', 'a.jpg', null], $this->connection->fetchNumeric('SELECT name, extension, path, found FROM tl_photos'));
    }

    public function testFilesDbafsPreservesHistoricalTranslationsWithoutDeclaringThemGlobally(): void
    {
        $this->connection->insert('tl_files', [
            'uuid' => Uuid::v4()->toBinary(),
            'path' => 'files/a.jpg',
            'type' => 'file',
            'meta' => serialize(['en' => ['custom' => 'Skyline']]),
        ]);

        $files = self::getContainer()->get('contao.filesystem.dbafs.files');
        $metadata = $files->getRecord('a.jpg')->getExtraMetadata();

        $this->assertSame('Skyline', $metadata->forLocale('de', 'en')->get('custom'));

        $fields = $files->getMetadataFields();
        $this->assertArrayHasKey('importantPart', $fields);
        $this->assertArrayHasKey('textTrack', $fields);
        $this->assertInstanceOf(Localized::class, $fields['title']->type);
        $this->assertArrayNotHasKey('custom', $fields);

        $changeSet = $files->computeExtraMetadataChangeSet('a.jpg', $metadata->withLocalized('title', 'de', 'München'));
        $files->applyExtraMetadataChangeSet('a.jpg', $changeSet);

        $updated = $files->getRecord('a.jpg')->getExtraMetadata();
        $this->assertSame(['en' => ['custom' => 'Skyline'], 'de' => ['title' => 'München']], $updated->getTranslations());

        $changeSet = $files->computeExtraMetadataChangeSet('a.jpg', $updated->without('custom'));
        $files->applyExtraMetadataChangeSet('a.jpg', $changeSet);
        $this->assertSame(['de' => ['title' => 'München']], $files->getRecord('a.jpg')->getExtraMetadata()->getTranslations());
    }

    public function testOverlappingStoresWriteOnlyTheirOwnFields(): void
    {
        $this->connection->insert('tl_files', [
            'uuid' => Uuid::v4()->toBinary(),
            'path' => 'files/photos/a.jpg',
            'type' => 'file',
            'meta' => serialize(['en' => ['title' => 'Munich']]),
        ]);

        $photos = $this->createDbafs('tl_photos');
        $photos->addMetadataMapper(new PhotoMapper());

        $registry = $this->createStub(VirtualFilesystemRegistry::class);
        $registry
            ->method('getIdentity')
            ->willReturn('files')
        ;

        $manager = new DbafsManager($this->dispatcher, $registry, new CompositeMetadataValidator());
        $manager->register(self::getContainer()->get('contao.filesystem.dbafs.files'), 'files', self::getContainer()->get('contao.filesystem.virtual.files'));
        $manager->register($photos, 'files/photos', $this->createStub(VirtualFilesystemInterface::class));

        $path = 'files/photos/a.jpg';
        $location = new Location(48.137154, 11.576124);

        $metadata = $manager->getExtraMetadata($path)
            ->with('location', $location)
            ->withLocalized('credit', 'en', 'Alice')
        ;

        $manager->setExtraMetadata($path, $metadata);

        $this->assertSame(serialize(['en' => ['title' => 'Munich']]), $this->connection->fetchOne('SELECT meta FROM tl_files'));
        $this->assertSame([48.137154, 11.576124, '{"en":"Alice"}'], $this->connection->fetchNumeric('SELECT location_lat, location_long, credit FROM tl_photos'));

        $stored = $manager->getExtraMetadata($path)->get('location');
        $this->assertInstanceOf(Location::class, $stored);
        $this->assertSame($location->latitude, $stored->latitude);
        $this->assertSame($location->longitude, $stored->longitude);
        $this->assertSame(['en' => ['title' => 'Munich', 'credit' => 'Alice']], $manager->getExtraMetadata($path)->getTranslations());

        $manager->setExtraMetadata($path, new ExtraMetadata(['location' => $location]));

        $this->assertSame([], $manager->getExtraMetadata($path)->getTranslations());
        $this->assertSame([48.137154, 11.576124, null], $this->connection->fetchNumeric('SELECT location_lat, location_long, credit FROM tl_photos'));

        $manager->setExtraMetadata($path, new ExtraMetadata());

        $this->assertSame([null, null], $this->connection->fetchNumeric('SELECT location_lat, location_long FROM tl_photos'));
    }

    public function testRejectsUndeclaredMetadataColumns(): void
    {
        $mapper = $this->createStub(MetadataMapperInterface::class);
        $mapper
            ->method('getFields')
            ->willReturn([new MetadataField('author')])
        ;
        $mapper
            ->method('getColumns')
            ->willReturn(['credit'])
        ;
        $mapper
            ->method('fromDatabase')
            ->willReturn(new ExtraMetadata())
        ;
        $mapper
            ->method('toDatabase')
            ->willReturn(['unexpected' => 'Alice'])
        ;

        $photos = $this->createDbafs('tl_photos');
        $photos->addMetadataMapper($mapper);

        $changeSet = $photos->computeExtraMetadataChangeSet('a.jpg', new ExtraMetadata(['author' => 'Alice']));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Undeclared metadata column "unexpected".');

        $photos->applyExtraMetadataChangeSet('a.jpg', $changeSet);
    }

    private function createDbafs(string $table): Dbafs
    {
        return new Dbafs(new HashGenerator('md5'), $this->connection, $this->dispatcher, $this->createStub(VirtualFilesystemInterface::class), $table);
    }
}

final readonly class Location
{
    public function __construct(
        public float $latitude,
        public float $longitude,
    ) {
    }
}

final class PhotoMapper implements MetadataMapperInterface
{
    public function getFields(): iterable
    {
        yield new MetadataField('location', Location::class);
        yield new MetadataField('credit', Localized::of('string'));
    }

    public function getColumns(): array
    {
        return ['location_lat', 'location_long', 'credit'];
    }

    public function fromDatabase(array $row): ExtraMetadata
    {
        $metadata = new ExtraMetadata();

        if (isset($row['location_lat'], $row['location_long'])) {
            $metadata = $metadata->with('location', new Location((float) $row['location_lat'], (float) $row['location_long']));
        }

        if (isset($row['credit'])) {
            $metadata = $metadata->with('credit', new LocalizedValue(json_decode($row['credit'], true, flags: JSON_THROW_ON_ERROR)));
        }

        return $metadata;
    }

    public function toDatabase(ExtraMetadata $metadata): array
    {
        $location = $metadata->get('location');

        return [
            'location_lat' => $location?->latitude,
            'location_long' => $location?->longitude,
            'credit' => $metadata->has('credit') ? json_encode($metadata->get('credit')->all(), JSON_THROW_ON_ERROR) : null,
        ];
    }
}
