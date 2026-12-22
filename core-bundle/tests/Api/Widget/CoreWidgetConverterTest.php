<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Api\Widget;

use Contao\ApiBundle\Exception\InvalidInputException;
use Contao\ApiBundle\Relation\VirtualFilesystemRelationDefinition;
use Contao\CheckBox;
use Contao\CheckBoxWizard;
use Contao\ChmodTable;
use Contao\CoreBundle\Api\Widget\CoreWidgetConverter;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Widget\DateValueFormatter;
use Contao\CudTable;
use Contao\DataContainer;
use Contao\FileTree;
use Contao\ImageSize;
use Contao\InputUnit;
use Contao\KeyValueWizard;
use Contao\ListWizard;
use Contao\MetaWizard;
use Contao\ModuleWizard;
use Contao\OptionWizard;
use Contao\PageTree;
use Contao\Password;
use Contao\Picker;
use Contao\RadioButton;
use Contao\RadioTable;
use Contao\RootPageDependentSelect;
use Contao\RowWizard;
use Contao\SectionWizard;
use Contao\SelectMenu;
use Contao\SerpPreview;
use Contao\StringUtil;
use Contao\TableWizard;
use Contao\TextArea;
use Contao\TextField;
use Contao\TimePeriod;
use Contao\Upload;
use Contao\Widget;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CoreWidgetConverterTest extends TestCase
{
    private array|null $widgets;

    protected function setUp(): void
    {
        $this->widgets = $GLOBALS['BE_FFL'] ?? null;

        $GLOBALS['BE_FFL'] = [
            'text' => TextField::class,
            'textarea' => TextArea::class,
            'select' => SelectMenu::class,
            'radio' => RadioButton::class,
            'checkbox' => CheckBox::class,
            'password' => Password::class,
            'fileTree' => FileTree::class,
            'pageTree' => PageTree::class,
        ];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['BE_FFL']);

        if (null !== $this->widgets) {
            $GLOBALS['BE_FFL'] = $this->widgets;
        }
    }

    public function testConvertsFilterValuesToTheStoredValues(): void
    {
        $converter = new CoreWidgetConverter(new DateValueFormatter($this->createStub(ContaoFramework::class)));
        $boolean = $converter->getFilterSchema(['inputType' => 'checkbox'], ['type' => 'boolean']);
        $date = $converter->getFilterSchema(['inputType' => 'text'], ['type' => ['string', 'null'], 'format' => 'date-time']);
        $period = $converter->getFilterSchema(['inputType' => 'text', 'flag' => DataContainer::SORT_YEAR_DESC], ['type' => 'string']);
        $choice = $converter->getFilterSchema(['inputType' => 'select'], ['type' => ['integer', 'null'], 'enum' => [1, 2, null]]);
        $string = $converter->getFilterSchema(['inputType' => 'text'], ['type' => 'string', 'maxLength' => 255]);

        $this->assertSame(['type' => 'boolean'], $boolean);
        $this->assertSame(['type' => 'string', 'format' => 'date-time'], $date);
        $this->assertSame(['type' => 'string', 'format' => 'date-time', 'description' => 'ISO 8601 date-time inside the year, or an empty string for records without a date.'], $period);
        $this->assertSame(['type' => 'string', 'examples' => ['1', '2']], $choice);
        $this->assertSame(['type' => 'string'], $string);

        $this->assertSame('1', $converter->convertToFilterValue('true', [], $boolean));
        $this->assertSame('', $converter->convertToFilterValue('0', [], $boolean));
        $this->assertSame('1714521600', $converter->convertToFilterValue('2024-05-01T00:00:00Z', [], $date));
        $this->assertSame('1714514400', $converter->convertToFilterValue('2024-05-01T00:00:00.123456789+02:00', [], $date));
        $this->assertSame('1714521600', $converter->convertToFilterValue('2024-05-01T00:00:00Z', [], $period));
        $this->assertSame('2', $converter->convertToFilterValue('2', [], $choice));
        $this->assertSame('a', $converter->convertToFilterValue('a', [], $string));
    }

    #[DataProvider('provideInvalidFilterValues')]
    public function testRejectsInvalidFilterValues(string $value, array $schema, string $message): void
    {
        $converter = new CoreWidgetConverter(new DateValueFormatter($this->createStub(ContaoFramework::class)));

        $this->expectException(InvalidInputException::class);
        $this->expectExceptionMessage($message);

        $converter->convertToFilterValue($value, [], $schema);
    }

    public static function provideInvalidFilterValues(): iterable
    {
        $date = ['type' => 'string', 'format' => 'date-time'];
        $message = 'Use an ISO 8601 date-time like 2024-05-01T00:00:00+00:00.';

        yield 'no boolean' => ['maybe', ['type' => 'boolean'], 'Use true or false.'];
        yield 'Unix timestamp' => ['1714521600', $date, $message];
        yield 'invalid month' => ['2024-13-01T00:00:00Z', $date, $message];
        yield 'null byte' => ["2024-05-01T00:00:00Z\0", $date, $message];
    }

    public function testSupportsCoreWidgetsAndTheirSubclasses(): void
    {
        $converter = new CoreWidgetConverter(new DateValueFormatter($this->createStub(ContaoFramework::class)));

        foreach (array_keys($GLOBALS['BE_FFL']) as $inputType) {
            $this->assertTrue($converter->supports(['inputType' => $inputType]));
        }

        $widget = new class extends TextField {
            public function __construct()
            {
            }
        };

        $GLOBALS['BE_FFL']['custom'] = $widget::class;
        $GLOBALS['BE_FFL']['unsupported'] = Widget::class;

        $this->assertTrue($converter->supports(['inputType' => 'custom']));
        $this->assertFalse($converter->supports(['inputType' => 'unsupported']));
        $this->assertFalse($converter->supports(['inputType' => 'unknown']));
        $this->assertFalse($converter->supports([]));
    }

    public function testConvertsStoredSelectionsToTypedApiArrays(): void
    {
        $config = ['inputType' => 'select'];
        $schema = ['type' => 'array', 'items' => ['type' => 'integer']];

        $converter = new CoreWidgetConverter(new DateValueFormatter($this->createStub(ContaoFramework::class)));

        $this->assertSame([12, 34], $converter->convertToApiValue(serialize(['12', '34']), $config, $schema));
        $this->assertSame([12, 34], $converter->convertToApiValue('12,34', $config + ['eval' => ['csv' => ',']], $schema));
        $this->assertSame([12, 34], $converter->convertToApiValue('[12,34]', $config + ['sql' => ['type' => 'json']], $schema));
        $this->assertSame([], $converter->convertToApiValue(null, $config, $schema));
        $this->assertSame([], $converter->convertToApiValue('', $config, $schema));
        $this->assertFalse($converter->convertToApiValue('', ['inputType' => 'checkbox'], ['type' => 'boolean']));
        $this->assertSame(1.5, $converter->convertToApiValue('1.5', $config, ['type' => 'number']));
    }

    public function testConvertsBinaryFileReferencesAndFormSelections(): void
    {
        $uuid = '12345678-1234-1234-1234-123456789abc';
        $binary = StringUtil::uuidToBin($uuid);
        $config = ['inputType' => 'fileTree'];

        $converter = new CoreWidgetConverter(new DateValueFormatter($this->createStub(ContaoFramework::class)));
        $schema = $converter->getSchema($config, ['type' => 'string', 'maxLength' => 16]);

        $this->assertSame(['type' => ['string', 'null'], 'format' => 'uuid'], $schema);
        $this->assertSame($uuid, $converter->convertToApiValue($binary, $config, $schema));
        $this->assertNull($converter->convertToApiValue('', $config, $schema));
        $this->assertNull($converter->convertToApiValue(null, $config, $schema));
        $this->assertSame($binary, $converter->convertToApiValue($binary, $config + ['eval' => ['binary' => false]], $schema));
        $this->assertSame($uuid, $converter->convertToApiValue($uuid, $config + ['eval' => ['binary' => false]], $schema));

        $arraySchema = $converter->getSchema($config + ['eval' => ['multiple' => true]], []);
        $this->assertSame([$uuid, $uuid], $converter->convertToApiValue(serialize([$binary, $binary]), $config, $arraySchema));
        $this->assertSame($uuid.','.$uuid, $converter->convertToFormValue([$uuid, $uuid], $config, $arraySchema));
        $this->assertSame($uuid, $converter->convertToFormValue($uuid, $config, $schema));
    }

    public function testProvidesFileRelationMetadata(): void
    {
        $converter = new CoreWidgetConverter(new DateValueFormatter($this->createStub(ContaoFramework::class)));
        $relation = $converter->getRelation(['inputType' => 'fileTree']);

        $this->assertNotNull($relation);
        $this->assertSame('files', $relation->filesystem);
        $this->assertSame(VirtualFilesystemRelationDefinition::UUID, $relation->identifier);
        $this->assertSame(VirtualFilesystemRelationDefinition::UUID, $converter->getRelation(['inputType' => 'fileTree', 'eval' => ['binary' => false]])?->identifier);
        $this->assertNull($converter->getRelation(['inputType' => 'text']));
    }

    public function testPreparesFormInputInsteadOfSerializedStorage(): void
    {
        $schema = ['type' => 'array', 'items' => ['type' => 'integer']];
        $converter = new CoreWidgetConverter(new DateValueFormatter($this->createStub(ContaoFramework::class)));

        $this->assertSame(['12', '34'], $converter->convertToFormValue([12, 34], ['inputType' => 'select'], $schema));
        $this->assertSame('12,34', $converter->convertToFormValue([12, 34], ['inputType' => 'pageTree'], $schema));
        $this->assertSame('', $converter->convertToFormValue([], ['inputType' => 'pageTree'], $schema));
        $this->assertSame('', $converter->convertToFormValue(false, ['inputType' => 'checkbox'], ['type' => 'boolean']));
        $this->assertSame('1', $converter->convertToFormValue(true, ['inputType' => 'checkbox'], ['type' => 'boolean']));
        $this->assertSame('', $converter->convertToFormValue(null, ['inputType' => 'text'], ['type' => 'string']));
    }

    #[DataProvider('provideStructuredWidgets')]
    public function testConvertsStructuredWidgets(string $widget, array $stored, mixed $expected): void
    {
        $GLOBALS['BE_FFL']['structured'] = $widget;
        $config = ['inputType' => 'structured', 'sql' => ['type' => 'blob']];

        $converter = new CoreWidgetConverter(new DateValueFormatter($this->createStub(ContaoFramework::class)));
        $schema = $converter->getSchema($config, ['type' => 'string', 'maxLength' => 16, 'enum' => ['irrelevant']]);
        $api = $converter->convertToApiValue(serialize($stored), $config, $schema);

        $this->assertTrue($converter->supports($config));
        $this->assertSame(json_encode($expected, JSON_THROW_ON_ERROR), json_encode($api, JSON_THROW_ON_ERROR));
        $this->assertArrayNotHasKey('enum', $schema);
        $this->assertArrayNotHasKey('maxLength', $schema);

        $validator = new Validator();
        $this->assertTrue($validator->validate($api, json_decode(json_encode($schema, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR))->isValid());

        $form = $converter->convertToFormValue($api, $config, $schema);
        $this->assertSame(json_encode($api, JSON_THROW_ON_ERROR), json_encode($converter->convertToApiValue(serialize($form), $config, $schema), JSON_THROW_ON_ERROR));
    }

    public static function provideStructuredWidgets(): iterable
    {
        yield 'list' => [ListWizard::class, [2 => 'first', 4 => 'second'], ['first', 'second']];
        yield 'table' => [TableWizard::class, [['a', 'b'], ['c', 'd']], [['a', 'b'], ['c', 'd']]];
        yield 'unit' => [InputUnit::class, ['value' => '12.5', 'unit' => 'px'], (object) ['value' => '12.5', 'unit' => 'px']];
        yield 'period' => [TimePeriod::class, ['value' => 12, 'unit' => 'days'], (object) ['value' => '12', 'unit' => 'days']];
        yield 'key value' => [KeyValueWizard::class, [['key' => 'foo', 'value' => 'bar']], [(object) ['key' => 'foo', 'value' => 'bar']]];
        yield 'options' => [OptionWizard::class, [['value' => 'a', 'label' => 'A', 'default' => '1', 'group' => '']], [(object) ['value' => 'a', 'label' => 'A', 'default' => true, 'group' => false]]];
        yield 'modules' => [ModuleWizard::class, [['mod' => 'content-42', 'col' => 'main', 'enable' => '1']], [(object) ['mod' => 'content-42', 'col' => 'main', 'enable' => true]]];
        yield 'sections' => [SectionWizard::class, [['title' => 'Test', 'id' => 'test', 'template' => '', 'position' => 'before']], [(object) ['title' => 'Test', 'id' => 'test', 'template' => '', 'position' => 'before']]];
        yield 'meta' => [MetaWizard::class, ['en' => ['title' => 'Test', 'custom' => 'Value']], (object) ['en' => (object) ['title' => 'Test', 'custom' => 'Value']]];
        yield 'empty meta' => [MetaWizard::class, [], new \stdClass()];
        yield 'root pages' => [RootPageDependentSelect::class, [1 => 12, 2 => 34], (object) ['1' => '12', '2' => '34']];
        yield 'image size' => [ImageSize::class, [100, 200, 'crop'], ['100', '200', 'crop']];
        yield 'empty image size' => [ImageSize::class, [], ['', '', '']];
        yield 'chmod' => [ChmodTable::class, ['u1', 'g2'], ['u1', 'g2']];
        yield 'cud' => [CudTable::class, ['tl_content::create'], ['tl_content::create']];
    }

    public function testDescribesTheImageSizeTuple(): void
    {
        $GLOBALS['BE_FFL']['imageSize'] = ImageSize::class;

        $converter = new CoreWidgetConverter(new DateValueFormatter($this->createStub(ContaoFramework::class)));
        $schema = $converter->getSchema(['inputType' => 'imageSize'], []);

        $this->assertStringContainsString('leave both dimensions empty and provide an image size reference', $schema['description']);
        $this->assertSame(['Optional width', 'Optional height', 'Resize mode or image size reference'], array_column($schema['prefixItems'], 'title'));
        $this->assertStringContainsString('pixels as a decimal string', $schema['prefixItems'][0]['description']);
        $this->assertStringContainsString('pixels as a decimal string', $schema['prefixItems'][1]['description']);
        $this->assertStringContainsString('integer ID of a database image size record', $schema['prefixItems'][2]['description']);
        $this->assertStringContainsString('string identifier for a configuration-based image size', $schema['prefixItems'][2]['description']);
        $this->assertSame(['crop', '42', 'content_teaser'], $schema['prefixItems'][2]['examples']);

        $validator = new Validator();
        $jsonSchema = json_decode(json_encode($schema, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);

        $this->assertTrue($validator->validate(['800', '600', 'crop'], $jsonSchema)->isValid());
        $this->assertTrue($validator->validate(['', '', '42'], $jsonSchema)->isValid());
        $this->assertTrue($validator->validate(['', '', 'content_teaser'], $jsonSchema)->isValid());
        $this->assertFalse($validator->validate(['wide', '600', 'crop'], $jsonSchema)->isValid());
    }

    public function testPreparesStructuredFormValues(): void
    {
        $GLOBALS['BE_FFL']['options'] = OptionWizard::class;
        $config = ['inputType' => 'options'];

        $converter = new CoreWidgetConverter(new DateValueFormatter($this->createStub(ContaoFramework::class)));
        $schema = $converter->getSchema($config, []);

        $this->assertSame(
            [['value' => 'a', 'label' => 'A', 'default' => '1', 'group' => '']],
            $converter->convertToFormValue([(object) ['value' => 'a', 'label' => 'A', 'default' => true]], $config, $schema),
        );

        $this->assertSame([], $converter->convertToFormValue([], $config, $schema));
    }

    public function testConvertsNestedListRows(): void
    {
        $GLOBALS['BE_FFL']['listWizard'] = ListWizard::class;
        $config = ['inputType' => 'listWizard', 'eval' => ['multiple' => true, 'nesting' => true], 'sql' => ['type' => 'blob']];
        $stored = [['item' => 'Foo', 'list' => [['item' => 'Bar'], ['item' => 'Baz']]], ['item' => 'Qux'], 'Quux'];

        $converter = new CoreWidgetConverter(new DateValueFormatter($this->createStub(ContaoFramework::class)));
        $schema = $converter->getSchema($config, ['type' => 'string']);
        $api = $converter->convertToApiValue(serialize($stored), $config, $schema);

        $this->assertSame(
            [
                ['item' => 'Foo', 'list' => [['item' => 'Bar', 'list' => []], ['item' => 'Baz', 'list' => []]]],
                ['item' => 'Qux', 'list' => []],
                'Quux',
            ],
            $api,
        );

        $validator = new Validator();
        $jsonSchema = json_decode(json_encode($schema, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);

        $this->assertTrue($validator->validate(json_decode(json_encode($api, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR), $jsonSchema)->isValid());
        $this->assertTrue($validator->validate(['first', 'second'], $jsonSchema)->isValid());
        $this->assertFalse($validator->validate([(object) ['item' => 'Foo', 'other' => 'Bar']], $jsonSchema)->isValid());

        $this->assertSame(
            [['item' => 'Foo', 'list' => [['item' => 'Bar', 'list' => []]]], 'Qux'],
            $converter->convertToFormValue([(object) ['item' => 'Foo', 'list' => [(object) ['item' => 'Bar']]], 'Qux'], $config, $schema),
        );

        $this->assertSame([], $converter->convertToApiValue('', $config, $schema));
    }

    public function testKeepsNullForNullableValues(): void
    {
        $converter = new CoreWidgetConverter(new DateValueFormatter($this->createStub(ContaoFramework::class)));
        $config = ['inputType' => 'text'];

        $this->assertNull($converter->convertToApiValue(null, $config, ['type' => ['integer', 'null']]));
        $this->assertSame(12, $converter->convertToApiValue('12', $config, ['type' => ['integer', 'null']]));
        $this->assertSame(0, $converter->convertToApiValue(null, $config, ['type' => 'integer']));
        $this->assertSame('', $converter->convertToFormValue(null, $config, ['type' => ['integer', 'null']]));
    }

    public function testRemovesTheUrlAttributeFlagFromInsertTags(): void
    {
        $converter = new CoreWidgetConverter(new DateValueFormatter($this->createStub(ContaoFramework::class)));
        $config = ['inputType' => 'text', 'eval' => ['rgxp' => 'url']];

        $this->assertSame('{{link_url::1}}', $converter->convertToApiValue('{{link_url::1|urlattr}}', $config, ['type' => ['string', 'null']]));
        $this->assertSame('/main-home', $converter->convertToApiValue('/main-home', $config, ['type' => ['string', 'null']]));
        $this->assertSame('{{link_url::1|urlattr}}', $converter->convertToApiValue('{{link_url::1|urlattr}}', ['inputType' => 'text'], ['type' => 'string']));
    }

    public function testSupportsAdditionalSelections(): void
    {
        $GLOBALS['BE_FFL']['wizard'] = CheckBoxWizard::class;
        $GLOBALS['BE_FFL']['radioTable'] = RadioTable::class;
        $GLOBALS['BE_FFL']['picker'] = Picker::class;

        $converter = new CoreWidgetConverter(new DateValueFormatter($this->createStub(ContaoFramework::class)));
        $schema = $converter->getSchema(['inputType' => 'wizard'], ['type' => 'string', 'enum' => ['a', 'b']]);

        $this->assertSame(['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['a', 'b']]], $schema);
        $this->assertSame(['a', 'b'], $converter->convertToApiValue(serialize(['a', 'b']), ['inputType' => 'wizard'], $schema));
        $this->assertTrue($converter->supports(['inputType' => 'radioTable']));

        $schema = $converter->getSchema(['inputType' => 'picker', 'eval' => ['multiple' => true]], []);
        $this->assertSame([12, 34], $converter->convertToApiValue(serialize(['12', '34']), ['inputType' => 'picker'], $schema));
        $this->assertSame('12,34', $converter->convertToFormValue([12, 34], ['inputType' => 'picker'], $schema));
    }

    public function testExcludesWidgetsWithoutAValueConversion(): void
    {
        $converter = new CoreWidgetConverter(new DateValueFormatter($this->createStub(ContaoFramework::class)));

        foreach ([Upload::class, SerpPreview::class, RowWizard::class] as $widget) {
            $GLOBALS['BE_FFL']['unsupported'] = $widget;
            $this->assertFalse($converter->supports(['inputType' => 'unsupported']));
        }
    }
}
