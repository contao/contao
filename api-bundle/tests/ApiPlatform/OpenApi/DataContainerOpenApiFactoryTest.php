<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\ApiBundle\Tests\ApiPlatform\OpenApi;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Operations;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\ResourceMetadataCollection;
use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use ApiPlatform\OpenApi\Model\Info;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\PathItem;
use ApiPlatform\OpenApi\Model\Paths;
use ApiPlatform\OpenApi\Model\RequestBody;
use ApiPlatform\OpenApi\Model\Response;
use ApiPlatform\OpenApi\Model\Schema;
use ApiPlatform\OpenApi\Model\Tag;
use ApiPlatform\OpenApi\OpenApi;
use ApiPlatform\State\Pagination\Pagination;
use Contao\ApiBundle\ApiPlatform\OpenApi\DataContainerOpenApiFactory;
use Contao\ApiBundle\DataContainer\DataContainerRelationDefinitionFactory;
use Contao\ApiBundle\DataContainer\DataContainerRelationResolver;
use Contao\ApiBundle\DataContainer\DataContainerWidgetFactory;
use Contao\ApiBundle\Dto\DataContainerRecord;
use Contao\ApiBundle\Schema\DataContainerSchemaFactory;
use Contao\ApiBundle\Widget\WidgetConverterRegistry;
use Contao\CheckBox;
use Contao\Controller;
use Contao\CoreBundle\Api\Widget\CoreWidgetConverter;
use Contao\CoreBundle\DataContainer\DcaHierarchy;
use Contao\CoreBundle\DataContainer\ForeignKeyParser;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Widget\DateValueFormatter;
use Contao\DataContainer;
use Contao\ImageSize;
use Contao\System;
use Contao\TestCase\ContaoTestCase;
use Contao\TextField;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Translation\LocaleSwitcher;

final class DataContainerOpenApiFactoryTest extends ContaoTestCase
{
    private ResourceMetadataCollectionFactoryInterface $relationMetadataFactory;

    protected function setUp(): void
    {
        parent::setUp();

        $container = $this->getContainerWithContaoConfiguration();
        System::setContainer($container);

        $GLOBALS['BE_FFL']['text'] = TextField::class;
        $GLOBALS['BE_FFL']['imageSize'] = ImageSize::class;
        $GLOBALS['BE_FFL']['checkbox'] = CheckBox::class;
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TL_DCA'], $GLOBALS['BE_FFL']);

        $this->resetStaticProperties([System::class]);

        parent::tearDown();
    }

    #[DataProvider('provideSortingConfigurations')]
    public function testGeneratesOpenApiFromResourceMetadata(int $mode, string $panelLayout, bool $fieldSortable, bool $hasSort): void
    {
        $controllerAdapter = $this->createAdapterMock(['loadDataContainer']);
        $controllerAdapter
            ->expects($this->once())
            ->method('loadDataContainer')
            ->with('tl_content')
            ->willReturnCallback(
                static function () use ($mode, $panelLayout, $fieldSortable): void {
                    $GLOBALS['TL_DCA']['tl_content']['list']['sorting'] = ['mode' => $mode, 'panelLayout' => $panelLayout];

                    $GLOBALS['TL_DCA']['tl_content']['fields'] = [
                        'id' => [
                            'sql' => ['type' => 'int', 'unsigned' => true, 'notnull' => true, 'default' => 0],
                        ],
                        'title' => [
                            'inputType' => 'text',
                            'sorting' => $fieldSortable,
                            'sql' => ['type' => 'varchar', 'length' => 255, 'default' => ''],
                            'eval' => [
                                'mandatory' => true,
                            ],
                        ],
                        'size' => [
                            'inputType' => 'imageSize',
                            'sql' => ['type' => 'varchar', 'length' => 255, 'default' => ''],
                        ],
                    ];
                },
            )
        ;

        $framework = $this->createContaoFrameworkStub([
            Controller::class => $controllerAdapter,
            System::class => $this->createAdapterStub(['loadLanguageFile']),
        ]);

        $schemaFactory = new DataContainerSchemaFactory($framework, new WidgetConverterRegistry([new CoreWidgetConverter(new DateValueFormatter($this->createStub(ContaoFramework::class)))]), $this->createRelationResolver(), $this->createLocaleSwitcher(), $this->createRelationDefinitionFactory(new WidgetConverterRegistry([new CoreWidgetConverter(new DateValueFormatter($this->createStub(ContaoFramework::class)))])), new DataContainerWidgetFactory());

        $resourceMetadataCollectionFactory = new class($this->createResourceMetadataCollection()) implements ResourceMetadataCollectionFactoryInterface {
            public function __construct(private readonly ResourceMetadataCollection $collection)
            {
            }

            public function create(string $resourceClass): ResourceMetadataCollection
            {
                return $this->collection;
            }
        };

        $decorated = new class($this->createOpenApi()) implements OpenApiFactoryInterface {
            public function __construct(private readonly OpenApi $openApi)
            {
            }

            public function __invoke(array $context = []): OpenApi
            {
                return $this->openApi;
            }
        };

        $factory = new DataContainerOpenApiFactory($decorated, $resourceMetadataCollectionFactory, $schemaFactory, new Pagination(), '/contao/api');

        $openApi = $factory();
        $schemas = $openApi->getComponents()->getSchemas();

        $this->assertInstanceOf(\ArrayObject::class, $schemas);
        $this->assertArrayHasKey('dc_content', $schemas->getArrayCopy());

        $componentSchema = $schemas['dc_content'];
        $this->assertInstanceOf(Schema::class, $componentSchema);
        $this->assertSame('object', $componentSchema['type']);

        $this->assertSame(
            [
                'type' => ['object', 'null'],
                'required' => ['iri'],
                'properties' => [
                    'id' => ['type' => ['integer', 'string'], 'readOnly' => true],
                    'iri' => ['type' => 'string', 'format' => 'iri-reference'],
                ],
                'additionalProperties' => false,
                'readOnly' => true,
            ],
            $componentSchema['properties']['id'],
        );

        $this->assertSame(['Optional width', 'Optional height', 'Resize mode or image size reference'], array_column($componentSchema['properties']['size']['prefixItems'], 'title'));
        $this->assertStringContainsString('integer ID of a database image size record', $componentSchema['properties']['size']['prefixItems'][2]['description']);

        $collectionPathItem = $openApi->getPaths()->getPath('/contao/api/dc/content');
        $this->assertInstanceOf(PathItem::class, $collectionPathItem);

        $getCollection = $collectionPathItem->getGet();
        $this->assertInstanceOf(Response::class, $getCollection->getResponses()['200']);
        $this->assertSame(['Article'], $getCollection->getTags());
        $this->assertSame(['Article'], $getCollection->getExtensionProperties()['x-apiplatform-tag']);
        $this->assertSame(['Article'], array_map(static fn (Tag $tag): string => $tag->getName(), $openApi->getTags()));

        $parameters = [];
        $sortingParameter = null;

        foreach ($getCollection->getParameters() as $parameter) {
            if ('sort' === $parameter->getName()) {
                $sortingParameter = $parameter;
            }

            $parameters[$parameter->getName()] = $parameter->getSchema();
        }

        $this->assertSame(['type' => 'integer', 'minimum' => 1, 'default' => 30, 'maximum' => 300], $parameters['itemsPerPage']);
        $this->assertSame(['type' => 'integer', 'minimum' => 1, 'default' => 1], $parameters['page']);

        if ($hasSort) {
            $this->assertSame(['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 1], $parameters['sort']);
            $this->assertSame('form', $sortingParameter->getStyle());
            $this->assertFalse($sortingParameter->getExplode());
        } else {
            $this->assertArrayNotHasKey('sort', $parameters);
        }

        $collectionSchema = $getCollection->getResponses()['200']->getContent()['application/ld+json']->getSchema();
        $this->assertSame('object', $collectionSchema['type']);
        $this->assertSame('#/components/schemas/dc_content', $collectionSchema['properties']['member']['items']['$ref']);
        $this->assertSame(DataContainer::MODE_TREE === $mode ? ['member', 'totalItems', 'truncated'] : ['member'], $collectionSchema['required']);
        $this->assertSame(DataContainer::MODE_TREE === $mode ? 'boolean' : null, $collectionSchema['properties']['truncated']['type'] ?? null);
        $this->assertSame(DataContainer::MODE_TREE === $mode ? 'integer' : null, $collectionSchema['properties']['totalItems']['type'] ?? null);

        $post = $collectionPathItem->getPost();
        $this->assertInstanceOf(RequestBody::class, $post->getRequestBody());
        $this->assertSame('#/components/schemas/dc_content_create', $post->getRequestBody()->getContent()['application/ld+json']->getSchema()['$ref']);
        $this->assertSame('#/components/schemas/dc_content', $post->getResponses()['201']->getContent()['application/ld+json']->getSchema()['$ref']);

        $itemPathItem = $openApi->getPaths()->getPath('/contao/api/dc/content/{id}');
        $this->assertInstanceOf(PathItem::class, $itemPathItem);
        $this->assertSame('#/components/schemas/dc_content', $itemPathItem->getGet()->getResponses()['200']->getContent()['application/ld+json']->getSchema()['$ref']);
        $this->assertSame('#/components/schemas/dc_content_update', $itemPathItem->getPatch()->getRequestBody()->getContent()['application/merge-patch+json']->getSchema()['$ref']);
        $this->assertSame('#/components/schemas/dc_content', $itemPathItem->getPatch()->getResponses()['200']->getContent()['application/ld+json']->getSchema()['$ref']);
        $this->assertSame(204, (int) array_key_first($itemPathItem->getDelete()->getResponses()));

        $move = $openApi->getPaths()->getPath('/contao/api/dc/content/{id}/move')->getPost();
        $this->assertSame(['target'], $schemas['dc_content_move']['required']);
        $this->assertSame(['first', 'last', 'after'], $schemas['dc_content_move']['properties']['position']['enum']);
        $this->assertArrayHasKey(200, $move->getResponses());
        $this->assertArrayNotHasKey(201, $move->getResponses());
        $this->assertSame('#/components/schemas/dc_content_move', $move->getRequestBody()->getContent()['application/ld+json']->getSchema()['$ref']);

        $link = $itemPathItem->getGet()->getResponses()['200']->getLinks()['move'];
        $this->assertSame($move->getOperationId(), $link->getOperationId());
        $this->assertSame(['id' => '$response.body#/id'], $link->getParameters()->getArrayCopy());
        $this->assertArrayNotHasKey('id', $schemas['dc_content_create']['properties']);
        $this->assertArrayNotHasKey('required', $schemas['dc_content_update']);
        $this->assertSame('Unrelated resource', $openApi->getPaths()->getPath('/unrelated')->getGet()->getSummary());

        $nestedParameter = $openApi->getPaths()->getPath('/contao/api/dc/content/{nested}/content')->getGet()->getParameters()[0];
        $this->assertSame('Nested parent chain alternating record IDs and resource segments, for example "4/content/5".', $nestedParameter->getDescription());
        $this->assertSame('4/content/5', $nestedParameter->getExample());
    }

    public static function provideSortingConfigurations(): iterable
    {
        yield 'sortable panel' => [DataContainer::MODE_SORTABLE, 'search,filter,sort,limit', true, true];
        yield 'no sort panel' => [DataContainer::MODE_SORTABLE, 'search,filter,limit', true, true];
        yield 'tree view' => [DataContainer::MODE_TREE, 'sort', true, false];
        yield 'no sortable fields' => [DataContainer::MODE_SORTABLE, 'sort', false, false];
    }

    #[DataProvider('providePanelConfigurations')]
    public function testDocumentsTheBackendFilterAndSearch(int $mode, string $panelLayout, bool $flagged, array|null $filter, array|null $search): void
    {
        $openApi = $this->createPanelOpenApi($mode, $panelLayout, $flagged);
        $parameters = [];

        foreach ($openApi->getPaths()->getPath('/contao/api/dc/content')->getGet()->getParameters() as $parameter) {
            $parameters[$parameter->getName()] = $parameter;
        }

        foreach (['filter' => $filter, 'search' => $search] as $name => $properties) {
            if (null === $properties) {
                $this->assertArrayNotHasKey($name, $parameters);

                continue;
            }

            $this->assertSame('deepObject', $parameters[$name]->getStyle());
            $this->assertTrue($parameters[$name]->getExplode());
            $this->assertSame($properties, $parameters[$name]->getSchema()['properties']);
            $this->assertFalse($parameters[$name]->getSchema()['additionalProperties']);
            $this->assertSame(DataContainer::MODE_TREE === $mode, str_contains($parameters[$name]->getDescription(), 'without their parents'));
        }

        if (null !== $search) {
            $this->assertSame(1, $parameters['search']->getSchema()['maxProperties']);
        }

        $this->assertSame(DataContainer::MODE_TREE === $mode, str_ends_with($openApi->getPaths()->getPath('/contao/api/dc/content')->getGet()->getResponses()[200]->getDescription(), 'not the number of matching records. If "truncated" is true, there are more records than the collection returns. Use filter or search to narrow the result when the limit is reached.'));
    }

    public static function providePanelConfigurations(): iterable
    {
        $filter = [
            'type' => ['type' => 'string'],
            'date' => ['type' => 'string', 'format' => 'date-time', 'description' => 'ISO 8601 date-time inside the month, or an empty string for records without a date.'],
            'published' => ['type' => 'boolean'],
            'start' => ['type' => 'string', 'format' => 'date-time'],
        ];

        $search = ['id' => ['type' => 'string'], 'title' => ['type' => 'string']];

        yield 'search and filter panel' => [DataContainer::MODE_SORTABLE, 'search,filter;sort,limit', true, $filter, $search];
        yield 'parent view' => [DataContainer::MODE_PARENT, 'filter,search,limit', true, $filter, $search];
        yield 'tree view' => [DataContainer::MODE_TREE, 'search,filter', true, $filter, $search];
        yield 'no search and filter panel' => [DataContainer::MODE_SORTABLE, 'sort,limit', true, $filter, $search];
        yield 'no panel' => [DataContainer::MODE_SORTABLE, '', true, $filter, $search];
        yield 'no flags' => [DataContainer::MODE_SORTABLE, 'search,filter', false, null, null];
    }

    public function testDocumentsTheSelectableProperties(): void
    {
        $openApi = $this->createPanelOpenApi(DataContainer::MODE_SORTABLE, '', true);

        foreach ([['/contao/api/dc/content', 'getGet'], ['/contao/api/dc/content/{id}', 'getGet'], ['/contao/api/dc/content/{id}', 'getPatch']] as [$path, $method]) {
            $parameters = [];

            foreach ($openApi->getPaths()->getPath($path)->$method()->getParameters() as $parameter) {
                $parameters[$parameter->getName()] = $parameter;
            }

            if ('getPatch' === $method) {
                $this->assertArrayNotHasKey('properties', $parameters);

                continue;
            }

            $this->assertSame(['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['id', 'title', 'type', 'date', 'published', 'start']], 'minItems' => 1, 'uniqueItems' => true], $parameters['properties']->getSchema(), $path);
            $this->assertSame('form', $parameters['properties']->getStyle());
            $this->assertFalse($parameters['properties']->getExplode());
        }
    }

    private function createPanelOpenApi(int $mode, string $panelLayout, bool $flagged): OpenApi
    {
        $controllerAdapter = $this->createAdapterStub(['loadDataContainer']);
        $controllerAdapter
            ->method('loadDataContainer')
            ->willReturnCallback(
                static function () use ($mode, $panelLayout, $flagged): void {
                    $GLOBALS['TL_DCA']['tl_content']['list']['sorting'] = ['mode' => $mode, 'panelLayout' => $panelLayout];

                    $GLOBALS['TL_DCA']['tl_content']['fields'] = [
                        'id' => ['sql' => ['type' => 'int', 'unsigned' => true, 'notnull' => true, 'default' => 0]],
                        'title' => ['inputType' => 'text', 'search' => $flagged, 'sql' => ['type' => 'string', 'default' => '']],
                        'type' => ['inputType' => 'text', 'filter' => $flagged, 'sql' => ['type' => 'string', 'default' => '']],
                        'date' => ['inputType' => 'text', 'filter' => $flagged, 'flag' => DataContainer::SORT_MONTH_DESC, 'sql' => ['type' => 'integer', 'default' => 0]],
                        'published' => ['inputType' => 'checkbox', 'filter' => $flagged, 'sql' => ['type' => 'string', 'default' => '']],
                        'start' => ['inputType' => 'text', 'filter' => $flagged, 'eval' => ['rgxp' => 'datim'], 'sql' => ['type' => 'integer', 'default' => 0]],
                    ];
                },
            )
        ;

        $framework = $this->createContaoFrameworkStub([
            Controller::class => $controllerAdapter,
            System::class => $this->createAdapterStub(['loadLanguageFile']),
        ]);

        $converters = new WidgetConverterRegistry([new CoreWidgetConverter(new DateValueFormatter($this->createStub(ContaoFramework::class)))]);
        $schemaFactory = new DataContainerSchemaFactory($framework, $converters, $this->createRelationResolver(), $this->createLocaleSwitcher(), $this->createRelationDefinitionFactory($converters), new DataContainerWidgetFactory());

        $resourceMetadataCollectionFactory = $this->createStub(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataCollectionFactory
            ->method('create')
            ->willReturn($this->createResourceMetadataCollection())
        ;

        $decorated = $this->createStub(OpenApiFactoryInterface::class);
        $decorated
            ->method('__invoke')
            ->willReturn($this->createOpenApi())
        ;

        return new DataContainerOpenApiFactory($decorated, $resourceMetadataCollectionFactory, $schemaFactory, new Pagination(), '/contao/api')();
    }

    public function testDoesNotLinkToAnUnsupportedMoveOperation(): void
    {
        $resource = new ApiResource(
            shortName: 'Content',
            operations: ['get' => new Get(uriTemplate: '/dc/content/{id}')],
            extraProperties: ['contao' => ['table' => 'tl_content', 'schema_path' => 'dc/content']],
        );

        $metadata = $this->createStub(ResourceMetadataCollectionFactoryInterface::class);
        $metadata
            ->method('create')
            ->willReturn(new ResourceMetadataCollection(DataContainerRecord::class, [$resource]))
        ;

        $decorated = $this->createStub(OpenApiFactoryInterface::class);
        $decorated
            ->method('__invoke')
            ->willReturn(new OpenApi(new Info('API', '1'), [], new Paths()))
        ;

        $framework = $this->createContaoFrameworkStub([
            Controller::class => $this->createAdapterStub(['loadDataContainer']),
            System::class => $this->createAdapterStub(['loadLanguageFile']),
        ]);

        $factory = new DataContainerOpenApiFactory($decorated, $metadata, new DataContainerSchemaFactory($framework, new WidgetConverterRegistry([new CoreWidgetConverter(new DateValueFormatter($this->createStub(ContaoFramework::class)))]), $this->createRelationResolver(), $this->createLocaleSwitcher(), $this->createRelationDefinitionFactory(new WidgetConverterRegistry([new CoreWidgetConverter(new DateValueFormatter($this->createStub(ContaoFramework::class)))])), new DataContainerWidgetFactory()), new Pagination(), '/contao/api');
        $openApi = $factory();

        $this->assertNull($openApi->getPaths()->getPath('/contao/api/dc/content/{id}')->getGet()->getResponses()['200']->getLinks());
        $this->assertNull($openApi->getPaths()->getPath('/contao/api/dc/content/{id}/move'));
    }

    public function testDoesNotDoublePrefixAlreadyPrefixedPaths(): void
    {
        $factory = new DataContainerOpenApiFactory(
            new class implements OpenApiFactoryInterface {
                public function __invoke(array $context = []): OpenApi
                {
                    return new OpenApi(new Info('Contao API', '1.0.0'), [], new Paths());
                }
            },
            new class implements ResourceMetadataCollectionFactoryInterface {
                public function create(string $resourceClass): ResourceMetadataCollection
                {
                    return new ResourceMetadataCollection(DataContainerRecord::class, []);
                }
            },
            new DataContainerSchemaFactory($this->createContaoFrameworkStub(), new WidgetConverterRegistry([new CoreWidgetConverter(new DateValueFormatter($this->createStub(ContaoFramework::class)))]), $this->createRelationResolver(), $this->createLocaleSwitcher(), $this->createRelationDefinitionFactory(new WidgetConverterRegistry([new CoreWidgetConverter(new DateValueFormatter($this->createStub(ContaoFramework::class)))])), new DataContainerWidgetFactory()),
            new Pagination(),
            '/contao/api',
        );

        $this->assertSame('/contao/api/dc/content', $factory->getPathForDataContainerResource('/contao/api/dc/content'));
    }

    private function createResourceMetadataCollection(): ResourceMetadataCollection
    {
        $operations = new Operations([
            'move' => new Post(uriTemplate: '/dc/content/{id}/move', extraProperties: ['contao' => ['action' => 'move']]),
            'get_collection' => new GetCollection(paginationItemsPerPage: 30, paginationMaximumItemsPerPage: 300, paginationClientItemsPerPage: true)
                ->withClass(DataContainerRecord::class)
                ->withShortName('Content')
                ->withUriTemplate('/dc/content'),
            'get' => new Get()
                ->withClass(DataContainerRecord::class)
                ->withShortName('Content')
                ->withUriTemplate('/dc/content/{id}'),
            'post' => new Post()
                ->withClass(DataContainerRecord::class)
                ->withShortName('Content')
                ->withUriTemplate('/dc/content'),
            'patch' => new Patch()
                ->withClass(DataContainerRecord::class)
                ->withShortName('Content')
                ->withUriTemplate('/dc/content/{id}'),
            'delete' => new Delete()
                ->withClass(DataContainerRecord::class)
                ->withShortName('Content')
                ->withUriTemplate('/dc/content/{id}'),
            'nested_get_collection' => new GetCollection(extraProperties: [
                'contao' => [
                    'recursive_parent' => ['table' => 'tl_content', 'parameter' => 'nested', 'segment' => 'content'],
                ],
            ])
                ->withClass(DataContainerRecord::class)
                ->withShortName('Content')
                ->withUriTemplate('/dc/content/{nested}/content'),
        ]);

        $resource = new ApiResource()
            ->withClass(DataContainerRecord::class)
            ->withShortName('Content')
            ->withRoutePrefix('/dc/content')
            ->withProvider('contao_api.api_platform.data_container_state_provider')
            ->withProcessor('contao_api.api_platform.data_container_state_processor')
            ->withExtraProperties([
                'contao' => [
                    'table' => 'tl_content',
                    'category' => 'Article',
                    'schema_path' => DataContainerOpenApiFactory::getSchemaPath('content'),
                ],
            ])
            ->withOperations($operations)
        ;

        return new ResourceMetadataCollection(DataContainerRecord::class, [$resource]);
    }

    private function createOpenApi(): OpenApi
    {
        $paths = new Paths();
        $paths->addPath('/contao/api/dc/content', new PathItem(post: new Operation(summary: 'Generic generated operation')));
        $paths->addPath('/unrelated', new PathItem(get: new Operation(summary: 'Unrelated resource')));

        return new OpenApi(new Info('Contao API', '1.0.0'), [], $paths);
    }

    private function createRelationResolver(): DataContainerRelationResolver
    {
        $connection = $this->createStub(Connection::class);

        $metadataFactory = $this->createStub(ResourceMetadataCollectionFactoryInterface::class);
        $metadataFactory
            ->method('create')
            ->willReturn(new ResourceMetadataCollection(DataContainerRecord::class, [
                new ApiResource(
                    operations: [new Get(name: 'content_get', extraProperties: ['contao' => ['parents' => []]])],
                    extraProperties: ['contao' => ['table' => 'tl_content']],
                ),
            ]))
        ;

        $this->relationMetadataFactory = $metadataFactory;

        return new DataContainerRelationResolver(
            $connection,
            $this->relationMetadataFactory,
            $this->createStub(RouterInterface::class),
            $this->createStub(DcaHierarchy::class),
        );
    }

    private function createLocaleSwitcher(): LocaleSwitcher
    {
        $localeSwitcher = $this->createStub(LocaleSwitcher::class);
        $localeSwitcher
            ->method('runWithLocale')
            ->willReturnCallback(static fn (string $locale, callable $callback): mixed => $callback($locale))
        ;

        return $localeSwitcher;
    }

    private function createRelationDefinitionFactory(WidgetConverterRegistry $converters): DataContainerRelationDefinitionFactory
    {
        return new DataContainerRelationDefinitionFactory(new ForeignKeyParser($this->createStub(Connection::class)), $converters, $this->relationMetadataFactory);
    }
}
