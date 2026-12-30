<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\ApiBundle\Tests\ApiPlatform\Metadata;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Operations;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Resource\Factory\MainControllerResourceMetadataCollectionFactory;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\ResourceMetadataCollection;
use ApiPlatform\Metadata\Resource\ResourceNameCollection;
use ApiPlatform\State\Exception\ParameterNotSupportedException;
use ApiPlatform\State\Pagination\PaginationOptions;
use ApiPlatform\State\Provider\ParameterProvider;
use ApiPlatform\Symfony\Routing\ApiLoader;
use Contao\ApiBundle\ApiPlatform\Metadata\DataContainerResourceMetadataCollectionFactory;
use Contao\ApiBundle\ApiPlatform\OpenApi\DataContainerOpenApiFactory;
use Contao\ApiBundle\Dto\DataContainerMove;
use Contao\ApiBundle\Dto\DataContainerRecord;
use Contao\Config;
use Contao\Controller;
use Contao\CoreBundle\Config\ResourceFinderInterface;
use Contao\CoreBundle\Framework\Adapter;
use Contao\DataContainer;
use Contao\DC_File;
use Contao\DC_Table;
use Contao\TestCase\ContaoTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;

final class DataContainerResourceMetadataCollectionFactoryTest extends ContaoTestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['TL_DCA']);

        parent::tearDown();
    }

    #[DataProvider('provideMaximums')]
    public function testBuildsMetadataForAllAvailableDataContainers(int $maximum, int $expectedMaximum): void
    {
        $decorated = $this->createStub(ResourceMetadataCollectionFactoryInterface::class);

        $extendedDcTableClass = new class extends DC_Table {
            public function __construct()
            {
            }
        }::class;

        $controllerAdapter = $this->createAdapterMock(['loadDataContainer']);
        $controllerAdapter
            ->expects($this->exactly(5))
            ->method('loadDataContainer')
            ->willReturnCallback(
                static function (string $table) use ($extendedDcTableClass): void {
                    $GLOBALS['TL_DCA'][$table]['config'] = match ($table) {
                        'tl_article' => [
                            'dataContainer' => DC_Table::class,
                            'ptable' => 'tl_page',
                            'ctable' => ['tl_content'],
                        ],
                        'tl_content' => [
                            'dataContainer' => DC_Table::class,
                            'ptable' => 'tl_article',
                        ],
                        'tl_log' => [
                            'dataContainer' => DC_Table::class,
                            'closed' => true,
                            'notDeletable' => true,
                        ],
                        'tl_page' => [
                            'dataContainer' => $extendedDcTableClass,
                            'ctable' => ['tl_article'],
                            'notDeletable' => true,
                        ],
                        'tl_settings' => [
                            'dataContainer' => DC_File::class,
                        ],
                        default => [],
                    };

                    $GLOBALS['TL_DCA'][$table]['fields'] = match ($table) {
                        'tl_article' => ['sorting' => []],
                        'tl_content' => ['pid' => []],
                        'tl_page' => ['pid' => [], 'sorting' => []],
                        default => [],
                    };

                    if ('tl_article' === $table) {
                        $GLOBALS['TL_DCA'][$table]['list']['sorting']['mode'] = DataContainer::MODE_TREE_EXTENDED;
                    }
                },
            )
        ;

        $framework = $this->createContaoFrameworkStub([Controller::class => $controllerAdapter, Config::class => $this->createConfigAdapter($maximum)]);
        $resourceFinder = $this->createResourceFinder(['tl_article', 'tl_content', 'tl_log', 'tl_page', 'tl_settings']);

        $factory = new DataContainerResourceMetadataCollectionFactory($decorated, $framework, $resourceFinder);
        $collection = $factory->create(DataContainerRecord::class);

        $this->assertCount(3, $collection);

        $resources = iterator_to_array($collection);

        $operation = iterator_to_array($resources[0]->getOperations())['contao_api_dc_article_get_collection'];
        $this->assertTrue($operation->getPaginationClientItemsPerPage());
        $this->assertSame($expectedMaximum, $operation->getPaginationMaximumItemsPerPage());
        $this->assertSame(min(30, $expectedMaximum), $operation->getPaginationItemsPerPage());

        $this->assertResource($resources[0], 'Article', 'tl_article', '/dc/article', 'article', true);
        $this->assertResource($resources[1], 'Content', 'tl_content', '/dc/article/{article_id}/content', 'article_content', true);
        $this->assertResource($resources[2], 'Page', 'tl_page', '/dc/page', 'page', false);
        $this->assertSame([['table' => 'tl_article', 'parameter' => 'article_id']], $resources[1]->getExtraProperties()['contao']['parents']);
        $this->assertSame('article/content', $resources[1]->getExtraProperties()['contao']['resource']);
        $this->assertSame('Article', $resources[1]->getExtraProperties()['contao']['category']);
    }

    public static function provideMaximums(): iterable
    {
        yield 'configured maximum' => [300, 300];
        yield 'below default page size' => [10, 10];
        yield 'unlimited backend' => [0, 30];
        yield 'invalid maximum' => [-1, 30];
    }

    public function testDelegatesForNonDataContainerResources(): void
    {
        $collection = new ResourceMetadataCollection('App\\Entity\\Foo');
        $framework = $this->createContaoFrameworkStub();
        $resourceFinder = $this->createStub(ResourceFinderInterface::class);

        $decorated = $this->createMock(ResourceMetadataCollectionFactoryInterface::class);
        $decorated
            ->expects($this->once())
            ->method('create')
            ->with('App\\Entity\\Foo')
            ->willReturn($collection)
        ;

        $factory = new DataContainerResourceMetadataCollectionFactory($decorated, $framework, $resourceFinder);

        $this->assertSame($collection, $factory->create('App\\Entity\\Foo'));
    }

    public function testDoesNotExposeMoveForRecordsWithoutPositionFields(): void
    {
        $adapter = $this->createAdapterStub(['loadDataContainer']);
        $adapter
            ->method('loadDataContainer')
            ->willReturnCallback(
                static function (string $table): void {
                    $GLOBALS['TL_DCA'][$table] = [
                        'config' => ['dataContainer' => DC_Table::class],
                        'fields' => ['id' => []],
                    ];
                },
            )
        ;

        $factory = new DataContainerResourceMetadataCollectionFactory(
            $this->createStub(ResourceMetadataCollectionFactoryInterface::class),
            $this->createContaoFrameworkStub([Controller::class => $adapter, Config::class => $this->createConfigAdapter()]),
            $this->createResourceFinder(['tl_user']),
        );

        $routes = $this->createApiLoader($factory)->load(null);

        $this->assertNull($routes->get('contao_api_dc_user_move'));
    }

    public function testGeneratesDistinctRoutesForEveryTable(): void
    {
        $adapter = $this->createAdapterMock(['loadDataContainer']);
        $adapter
            ->expects($this->exactly(4))
            ->method('loadDataContainer')
            ->willReturnCallback(
                static function (string $table): void {
                    $GLOBALS['TL_DCA'][$table]['config'] = ['dataContainer' => DC_Table::class];
                },
            )
        ;

        $factory = new DataContainerResourceMetadataCollectionFactory(
            $this->createStub(ResourceMetadataCollectionFactoryInterface::class),
            $this->createContaoFrameworkStub([Controller::class => $adapter, Config::class => $this->createConfigAdapter()]),
            $this->createResourceFinder(['tl_article', 'tl_articles', 'tl_calendar_events', 'tl_page']),
        );

        $loader = $this->createApiLoader($factory);

        $routes = $loader->load(null);
        $routes->addPrefix('/custom_api');

        $generator = new UrlGenerator($routes, new RequestContext());

        foreach (['tl_article', 'tl_articles', 'tl_calendar_events', 'tl_page'] as $table) {
            $resource = substr($table, 3);
            $this->assertSame('/custom_api/dc/'.$resource.'/42', $generator->generate('contao_api_dc_'.$resource.'_patch', ['id' => 42]));
            $this->assertSame('/custom_api/dc/'.$resource, $generator->generate('contao_api_dc_'.$resource.'_get_collection'));
            $this->assertSame('backend', $routes->get('contao_api_dc_'.$resource.'_patch')->getDefault('_scope'));
            $this->assertSame('api_platform.symfony.main_controller', $routes->get('contao_api_dc_'.$resource.'_patch')->getDefault('_controller'));
        }
    }

    public function testGeneratesRecursiveRoutesForSelfReferencingChildTables(): void
    {
        $adapter = $this->createAdapterStub(['loadDataContainer']);
        $adapter
            ->method('loadDataContainer')
            ->willReturnCallback(
                static function (string $table): void {
                    $GLOBALS['TL_DCA'][$table]['config'] = [
                        'dataContainer' => DC_Table::class,
                        'ctable' => ['tl_content'],
                    ];
                },
            )
        ;

        $factory = new DataContainerResourceMetadataCollectionFactory(
            $this->createStub(ResourceMetadataCollectionFactoryInterface::class),
            $this->createContaoFrameworkStub([Controller::class => $adapter, Config::class => $this->createConfigAdapter()]),
            $this->createResourceFinder(['tl_article', 'tl_content']),
        );

        $resources = iterator_to_array($factory->create(DataContainerRecord::class));
        $operation = iterator_to_array($resources[1]->getOperations())['contao_api_dc_article_content_nested_get'];

        $this->assertTrue($operation->getUriVariables()['nested']->getCompositeIdentifier());

        $routes = $this->createApiLoader($factory)->load(null);
        $generator = new UrlGenerator($routes, new RequestContext());
        $parameters = ['article_id' => 3, 'nested' => '4/content/5'];

        $this->assertSame('/dc/article/3/content/4/content/5/content', $generator->generate('contao_api_dc_article_content_nested_get_collection', $parameters));
        $this->assertSame('/dc/article/3/content/4/content/5/content/6', $generator->generate('contao_api_dc_article_content_nested_get', $parameters + ['id' => 6]));
        $this->assertSame('.+', $routes->get('contao_api_dc_article_content_nested_get')->getRequirement('nested'));

        $match = new UrlMatcher($routes, new RequestContext())->match('/dc/article/3/content/4/content/5/content');
        $this->assertSame('contao_api_dc_article_content_nested_get_collection', $match['_route']);
        $this->assertSame('4/content/5', $match['nested']);
    }

    public function testRejectsQueryParametersTheOperationsDoNotDeclare(): void
    {
        $adapter = $this->createAdapterStub(['loadDataContainer']);
        $adapter
            ->method('loadDataContainer')
            ->willReturnCallback(
                static function (string $table): void {
                    $GLOBALS['TL_DCA'][$table] = [
                        'config' => ['dataContainer' => DC_Table::class, 'ctable' => ['tl_content']],
                        'fields' => ['id' => [], 'pid' => []],
                    ];
                },
            )
        ;

        $factory = new DataContainerResourceMetadataCollectionFactory(
            $this->createStub(ResourceMetadataCollectionFactoryInterface::class),
            $this->createContaoFrameworkStub([Controller::class => $adapter, Config::class => $this->createConfigAdapter()]),
            $this->createResourceFinder(['tl_article', 'tl_content']),
        );

        $operations = [];

        foreach ($factory->create(DataContainerRecord::class) as $resource) {
            $operations += iterator_to_array($resource->getOperations());
        }

        $this->assertArrayHasKey('contao_api_dc_article_content_nested_move', $operations);

        foreach ($operations as $name => $operation) {
            $parameters = array_keys(iterator_to_array($operation->getParameters() ?? []));

            $this->assertTrue($operation->getStrictQueryParameterValidation(), $name);

            $expected = match (true) {
                $operation instanceof GetCollection => ['sort', 'filter', 'search', 'properties'],
                $operation instanceof Get => ['properties'],
                default => [],
            };

            $this->assertSame($expected, $parameters, $name);
        }
    }

    public function testAcceptsTheBackendFilterAndSearchOnCollections(): void
    {
        $adapter = $this->createAdapterStub(['loadDataContainer']);
        $adapter
            ->method('loadDataContainer')
            ->willReturnCallback(
                static function (string $table): void {
                    $GLOBALS['TL_DCA'][$table] = [
                        'config' => ['dataContainer' => DC_Table::class],
                        'fields' => ['id' => [], 'pid' => []],
                    ];
                },
            )
        ;

        $factory = new DataContainerResourceMetadataCollectionFactory(
            $this->createStub(ResourceMetadataCollectionFactoryInterface::class),
            $this->createContaoFrameworkStub([Controller::class => $adapter, Config::class => $this->createConfigAdapter()]),
            $this->createResourceFinder(['tl_content']),
        );

        $provider = new ParameterProvider(paginationOptions: new PaginationOptions(clientItemsPerPage: true));
        $operations = iterator_to_array($factory->create(DataContainerRecord::class)[0]->getOperations());

        $this->assertNull($provider->provide($operations['contao_api_dc_content_get_collection'], [], ['request' => Request::create('/?filter[type]=text&search[headline]=contao&sort=title&page=1')]));

        $this->expectException(ParameterNotSupportedException::class);

        $provider->provide($operations['contao_api_dc_content_get'], [], ['request' => Request::create('/?filter[type]=text')]);
    }

    public function testAcceptsTheSelectedPropertiesOnReadOperationsOnly(): void
    {
        $adapter = $this->createAdapterStub(['loadDataContainer']);
        $adapter
            ->method('loadDataContainer')
            ->willReturnCallback(
                static function (string $table): void {
                    $GLOBALS['TL_DCA'][$table] = [
                        'config' => ['dataContainer' => DC_Table::class],
                        'fields' => ['id' => [], 'pid' => []],
                    ];
                },
            )
        ;

        $factory = new DataContainerResourceMetadataCollectionFactory(
            $this->createStub(ResourceMetadataCollectionFactoryInterface::class),
            $this->createContaoFrameworkStub([Controller::class => $adapter, Config::class => $this->createConfigAdapter()]),
            $this->createResourceFinder(['tl_content']),
        );

        $provider = new ParameterProvider(paginationOptions: new PaginationOptions(clientItemsPerPage: true));
        $operations = iterator_to_array($factory->create(DataContainerRecord::class)[0]->getOperations());

        $this->assertNull($provider->provide($operations['contao_api_dc_content_get_collection'], [], ['request' => Request::create('/?properties[]=title&properties[]=pid')]));
        $this->assertNull($provider->provide($operations['contao_api_dc_content_get'], [], ['request' => Request::create('/?properties=title,pid')]));

        $this->expectException(ParameterNotSupportedException::class);

        $provider->provide($operations['contao_api_dc_content_patch'], [], ['request' => Request::create('/?properties=title')]);
    }

    public function testPassesTheParameterProviderWithoutQueryParameters(): void
    {
        $adapter = $this->createAdapterStub(['loadDataContainer']);
        $adapter
            ->method('loadDataContainer')
            ->willReturnCallback(
                static function (string $table): void {
                    $GLOBALS['TL_DCA'][$table] = [
                        'config' => ['dataContainer' => DC_Table::class],
                        'fields' => ['id' => [], 'pid' => []],
                    ];
                },
            )
        ;

        $factory = new DataContainerResourceMetadataCollectionFactory(
            $this->createStub(ResourceMetadataCollectionFactoryInterface::class),
            $this->createContaoFrameworkStub([Controller::class => $adapter, Config::class => $this->createConfigAdapter()]),
            $this->createResourceFinder(['tl_content']),
        );

        $provider = new ParameterProvider(paginationOptions: new PaginationOptions(clientItemsPerPage: true));
        $operations = iterator_to_array($factory->create(DataContainerRecord::class)[0]->getOperations());

        set_error_handler(static fn (int $severity, string $message): never => throw new \ErrorException($message, 0, $severity));

        try {
            foreach ($operations as $name => $operation) {
                $this->assertNull($provider->provide($operation, [], ['request' => Request::create('/')]), $name);

                try {
                    $provider->provide($operation, [], ['request' => Request::create('/?pid=1')]);

                    $this->fail($name.' accepted an unknown query parameter.');
                } catch (ParameterNotSupportedException) {
                }
            }
        } finally {
            restore_error_handler();
        }

        $this->assertArrayHasKey('contao_api_dc_content_patch', $operations);
    }

    #[DataProvider('provideCreationConfigurations')]
    public function testOnlyExposesPostForCreatableTables(bool|null $notCreatable, bool $creatable): void
    {
        $adapter = $this->createAdapterStub(['loadDataContainer']);
        $adapter
            ->method('loadDataContainer')
            ->willReturnCallback(
                static function (string $table) use ($notCreatable): void {
                    $config = ['dataContainer' => DC_Table::class];

                    if (null !== $notCreatable) {
                        $config['notCreatable'] = $notCreatable;
                    }

                    $GLOBALS['TL_DCA'][$table] = ['config' => $config, 'fields' => ['id' => []]];
                },
            )
        ;

        $factory = new DataContainerResourceMetadataCollectionFactory(
            $this->createStub(ResourceMetadataCollectionFactoryInterface::class),
            $this->createContaoFrameworkStub([Controller::class => $adapter, Config::class => $this->createConfigAdapter()]),
            $this->createResourceFinder(['tl_preview_link']),
        );

        $routes = $this->createApiLoader($factory)->load(null);

        $this->assertSame($creatable, \array_key_exists('contao_api_dc_preview_link_post', $routes->all()));
        $this->assertNotNull($routes->get('contao_api_dc_preview_link_get_collection'));
        $this->assertNotNull($routes->get('contao_api_dc_preview_link_get'));
        $this->assertNotNull($routes->get('contao_api_dc_preview_link_patch'));
        $this->assertNotNull($routes->get('contao_api_dc_preview_link_delete'));
    }

    public static function provideCreationConfigurations(): iterable
    {
        yield 'unset' => [null, true];
        yield 'explicitly creatable' => [false, true];
        yield 'not creatable' => [true, false];
    }

    #[DataProvider('provideEditingConfigurations')]
    public function testOnlyExposesWriteOperationsForEditableTables(bool|null $notEditable, bool $editable): void
    {
        $adapter = $this->createAdapterStub(['loadDataContainer']);
        $adapter
            ->method('loadDataContainer')
            ->willReturnCallback(
                static function (string $table) use ($notEditable): void {
                    $config = ['dataContainer' => DC_Table::class];

                    if (null !== $notEditable) {
                        $config['notEditable'] = $notEditable;
                    }

                    $GLOBALS['TL_DCA'][$table] = ['config' => $config, 'fields' => ['id' => [], 'sorting' => []]];
                },
            )
        ;

        $factory = new DataContainerResourceMetadataCollectionFactory(
            $this->createStub(ResourceMetadataCollectionFactoryInterface::class),
            $this->createContaoFrameworkStub([Controller::class => $adapter, Config::class => $this->createConfigAdapter()]),
            $this->createResourceFinder(['tl_preview_link']),
        );

        $routes = $this->createApiLoader($factory)->load(null);

        $this->assertSame($editable, \array_key_exists('contao_api_dc_preview_link_post', $routes->all()));
        $this->assertSame($editable, \array_key_exists('contao_api_dc_preview_link_patch', $routes->all()));
        $this->assertSame($editable, \array_key_exists('contao_api_dc_preview_link_move', $routes->all()));
        $this->assertNotNull($routes->get('contao_api_dc_preview_link_get_collection'));
        $this->assertNotNull($routes->get('contao_api_dc_preview_link_get'));
        $this->assertNotNull($routes->get('contao_api_dc_preview_link_delete'));
    }

    public static function provideEditingConfigurations(): iterable
    {
        yield 'unset' => [null, true];
        yield 'explicitly editable' => [false, true];
        yield 'not editable' => [true, false];
    }

    private function createApiLoader(ResourceMetadataCollectionFactoryInterface $factory): ApiLoader
    {
        $names = $this->createStub(ResourceNameCollectionFactoryInterface::class);
        $names
            ->method('create')
            ->willReturn(new ResourceNameCollection([DataContainerRecord::class]))
        ;

        $kernel = $this->createStub(KernelInterface::class);
        $kernel
            ->method('locateResource')
            ->willReturn(\dirname(new \ReflectionClass(ApiLoader::class)->getFileName(), 2).'/Bundle/Resources/config/routing')
        ;

        $container = $this->createStub(ContainerInterface::class);
        $container
            ->method('has')
            ->willReturn(true)
        ;

        return new ApiLoader($kernel, $names, new MainControllerResourceMetadataCollectionFactory($factory), $container, []);
    }

    private function assertResource(ApiResource $resource, string $expectedShortName, string $expectedTable, string $expectedRoutePrefix, string $operationPrefix, bool $deletable): void
    {
        $this->assertSame(DataContainerRecord::class, $resource->getClass());
        $this->assertSame($expectedShortName, $resource->getShortName());
        $this->assertSame('contao_api.api_platform.data_container_state_provider', $resource->getProvider());
        $this->assertSame('contao_api.api_platform.data_container_state_processor', $resource->getProcessor());
        $this->assertSame($expectedRoutePrefix, $resource->getRoutePrefix());
        $this->assertSame(['_scope' => 'backend'], $resource->getDefaults());
        $this->assertTrue($resource->getStateless());
        $this->assertSame("is_granted('ROLE_USER')", $resource->getSecurity());
        $this->assertSame($expectedTable, $resource->getExtraProperties()['contao']['table']);

        $expectedResource = str_starts_with($expectedTable, 'tl_') ? substr($expectedTable, 3) : $expectedTable;

        $this->assertSame(DataContainerOpenApiFactory::getSchemaPath($expectedResource), $resource->getExtraProperties()['contao']['schema_path']);
        $this->assertSame([], $resource->getMcp());

        $operations = $resource->getOperations();
        $this->assertInstanceOf(Operations::class, $operations);
        $this->assertCount($deletable ? 6 : 5, $operations);

        $operations = iterator_to_array($operations);

        foreach ($operations as $name => $operation) {
            $this->assertSame($name, $operation->getName());
            $this->assertSame($expectedTable, $operation->getExtraProperties()['contao']['table']);
            $this->assertSame('contao_api.api_platform.data_container_state_provider', $operation->getProvider());
            $this->assertSame('contao_api.api_platform.data_container_state_processor', $operation->getProcessor());
        }

        $this->assertOperation($operations['contao_api_dc_'.$operationPrefix.'_get_collection'], GetCollection::class, $expectedShortName, $expectedRoutePrefix);
        $this->assertOperation($operations['contao_api_dc_'.$operationPrefix.'_get'], Get::class, $expectedShortName, $expectedRoutePrefix.'/{id}');
        $this->assertOperation($operations['contao_api_dc_'.$operationPrefix.'_post'], Post::class, $expectedShortName, $expectedRoutePrefix);
        $this->assertOperation($operations['contao_api_dc_'.$operationPrefix.'_patch'], Patch::class, $expectedShortName, $expectedRoutePrefix.'/{id}');
        $this->assertOperation($operations['contao_api_dc_'.$operationPrefix.'_move'], Post::class, $expectedShortName, $expectedRoutePrefix.'/{id}/move');
        $this->assertSame(DataContainerMove::class, $operations['contao_api_dc_'.$operationPrefix.'_move']->getInput());
        $this->assertFalse($operations['contao_api_dc_'.$operationPrefix.'_move']->canRead());

        if ($deletable) {
            $this->assertOperation($operations['contao_api_dc_'.$operationPrefix.'_delete'], Delete::class, $expectedShortName, $expectedRoutePrefix.'/{id}');
        } else {
            $this->assertArrayNotHasKey('contao_api_dc_'.$operationPrefix.'_delete', $operations);
        }
    }

    private function assertOperation(HttpOperation $operation, string $expectedClass, string $expectedShortName, string $expectedUriTemplate): void
    {
        $this->assertInstanceOf($expectedClass, $operation);
        $this->assertSame(DataContainerRecord::class, $operation->getClass());
        $this->assertSame($expectedShortName, $operation->getShortName());
        $this->assertSame($expectedUriTemplate, $operation->getUriTemplate());
        $this->assertSame(['_scope' => 'backend'], $operation->getDefaults());
        $this->assertTrue($operation->getStateless());
        $this->assertSame("is_granted('ROLE_USER')", $operation->getSecurity());
        $this->assertNull($operation->getOpenapi());
    }

    /**
     * @param list<non-empty-string> $tables
     */
    private function createResourceFinder(array $tables): ResourceFinderInterface
    {
        return new class($tables) implements ResourceFinderInterface {
            /**
             * @param list<non-empty-string> $tables
             */
            public function __construct(private readonly array $tables)
            {
            }

            public function find(): Finder
            {
                return $this->createFinder();
            }

            public function findIn(string $subpath): Finder
            {
                return $this->createFinder();
            }

            private function createFinder(): Finder
            {
                return new class($this->tables) extends Finder {
                    public function __construct(private readonly array $tables)
                    {
                    }

                    public function getIterator(): \Iterator
                    {
                        foreach ($this->tables as $table) {
                            yield $table.'.php' => new SplFileInfo($table.'.php', '', $table.'.php');
                        }
                    }
                };
            }
        };
    }

    /**
     * @return Adapter<Config>
     */
    private function createConfigAdapter(int $maximum = 300): Adapter
    {
        $adapter = $this->createAdapterStub(['get']);
        $adapter
            ->method('get')
            ->willReturn($maximum)
        ;

        return $adapter;
    }
}
