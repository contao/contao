<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

use Contao\CoreBundle\DataContainer\PaletteManipulator;

$GLOBALS['TL_DCA']['tl_content']['fields']['row_wizard_basic'] = [
    'label' => ['Basic row wizard', ''],
    'inputType' => 'rowWizard',
    'fields' => [
        'name' => [
            'label' => ['Name', ''],
            'inputType' => 'text',
        ],
        'number' => [
            'label' => ['Number', ''],
            'inputType' => 'text',
            'eval' => ['rgxp' => 'natural'],
        ],
        'type' => [
            'label' => ['Type', ''],
            'inputType' => 'select',
            'options' => ['a', 'b', 'c'],
        ],
    ],
    'eval' => ['actions' => ['copy', 'delete', 'enable'], 'tl_class' => 'clr'],
];

$GLOBALS['TL_DCA']['tl_content']['fields']['row_wizard_with_min'] = [
    'label' => ['Row wizard with min', ''],
    'inputType' => 'rowWizard',
    'fields' => [
        'name' => [
            'label' => ['Name', ''],
            'inputType' => 'text',
        ],
    ],
    'eval' => ['min' => 3, 'tl_class' => 'clr'],
];

$GLOBALS['TL_DCA']['tl_content']['fields']['row_wizard_with_max'] = [
    'label' => ['Row wizard with max', ''],
    'inputType' => 'rowWizard',
    'fields' => [
        'name' => [
            'label' => ['Name', ''],
            'inputType' => 'text',
        ],
    ],
    'eval' => ['max' => 3, 'tl_class' => 'clr'],
];

$GLOBALS['TL_DCA']['tl_content']['fields']['row_wizard_with_limited_actions'] = [
    'label' => ['Limited row wizard', ''],
    'inputType' => 'rowWizard',
    'fields' => [
        'name' => [
            'label' => ['Name', ''],
            'inputType' => 'text',
        ],
    ],
    'eval' => ['actions' => ['copy', 'edit'], 'sortable' => false, 'tl_class' => 'clr'],
];

$GLOBALS['TL_DCA']['tl_content']['fields']['row_wizard_with_mandatory'] = [
    'label' => ['Row wizard with mandatory field', ''],
    'inputType' => 'rowWizard',
    'fields' => [
        'name' => [
            'label' => ['Name', ''],
            'inputType' => 'text',
            'eval' => ['mandatory' => true],
        ],
    ],
    'eval' => ['tl_class' => 'clr'],
];

$GLOBALS['TL_DCA']['tl_content']['fields']['row_wizard_nested'] = [
    'label' => ['Nested row wizard', ''],
    'inputType' => 'rowWizard',
    'fields' => [
        'title' => [
            'label' => ['Title', ''],
            'inputType' => 'text',
        ],
        'items' => [
            'label' => ['Items', ''],
            'inputType' => 'rowWizard',
            'fields' => [
                'name' => [
                    'label' => ['Name', ''],
                    'inputType' => 'text',
                ],
            ],
        ],
    ],
    'eval' => ['tl_class' => 'clr'],
];

$GLOBALS['TL_DCA']['tl_content']['fields']['row_wizard_with_chosen'] = [
    'label' => ['Row wizard with chosen select', ''],
    'inputType' => 'rowWizard',
    'fields' => [
        'type' => [
            'label' => ['Type', ''],
            'inputType' => 'select',
            'options' => ['a', 'b', 'c'],
            'eval' => ['chosen' => true],
        ],
    ],
    'eval' => ['tl_class' => 'clr'],
];

$GLOBALS['TL_DCA']['tl_content']['fields']['table_wizard_basic'] = [
    'label' => ['Table wizard basic', ''],
    'inputType' => 'tableWizard',
    'eval' => ['multiple' => true, 'tl_class' => 'clr'],
];

PaletteManipulator::create()
    ->addField('table_wizard_basic', 'table_legend', PaletteManipulator::POSITION_APPEND)
    ->applyToPalette('table', 'tl_content')
;

PaletteManipulator::create()
    ->addField(['row_wizard_basic', 'row_wizard_with_min', 'row_wizard_with_max', 'row_wizard_with_limited_actions', 'row_wizard_nested', 'row_wizard_with_chosen'], 'text_legend', PaletteManipulator::POSITION_APPEND)
    ->applyToPalette('text', 'tl_content')
;

// A mandatory field in a hidden row would block saving the other row wizards
$GLOBALS['TL_DCA']['tl_content']['palettes']['row_wizard_mandatory'] = '{type_legend},type,row_wizard_with_mandatory';

$GLOBALS['TL_DCA']['tl_content']['fields']['list_wizard_basic'] = [
    'label' => ['List wizard basic', ''],
    'inputType' => 'listWizard',
    'eval' => ['multiple' => true, 'tl_class' => 'clr'],
];

PaletteManipulator::create()
    ->addField('list_wizard_basic', 'list_legend', PaletteManipulator::POSITION_APPEND)
    ->applyToPalette('list', 'tl_content')
;

$GLOBALS['TL_DCA']['tl_content']['fields']['date_picker_time'] = [
    'label' => ['Date picker time', ''],
    'inputType' => 'text',
    'eval' => ['rgxp' => 'time', 'datepicker' => true, 'tl_class' => 'clr wizard'],
];

$GLOBALS['TL_CONFIG']['customFormat'] = 'd.m.Y';

$GLOBALS['TL_DCA']['tl_content']['fields']['date_picker_custom'] = [
    'label' => ['Date picker custom', ''],
    'inputType' => 'text',
    'eval' => ['rgxp' => 'custom', 'datepicker' => true, 'tl_class' => 'clr wizard'],
];

PaletteManipulator::create()
    ->addField(['date_picker_time', 'date_picker_custom'], 'list_legend', PaletteManipulator::POSITION_APPEND)
    ->applyToPalette('list', 'tl_content')
;

$GLOBALS['TL_DCA']['tl_content']['fields']['auto_submit_radio'] = [
    'label' => ['Auto submit radio', ''],
    'inputType' => 'radio',
    'options' => ['a', 'b'],
    'eval' => ['submitOnChange' => true, 'tl_class' => 'clr'],
];

$GLOBALS['TL_DCA']['tl_content']['fields']['auto_submit_checkboxes'] = [
    'label' => ['Auto submit checkboxes', ''],
    'inputType' => 'checkbox',
    'options' => ['a', 'b'],
    'eval' => ['multiple' => true, 'submitOnChange' => true, 'tl_class' => 'clr'],
];

$GLOBALS['TL_DCA']['tl_content']['fields']['auto_submit_date'] = [
    'label' => ['Auto submit date', ''],
    'inputType' => 'text',
    'eval' => ['rgxp' => 'date', 'datepicker' => true, 'submitOnChange' => true, 'tl_class' => 'clr wizard'],
];

PaletteManipulator::create()
    ->addField(['auto_submit_radio', 'auto_submit_checkboxes', 'auto_submit_date'], 'list_legend', PaletteManipulator::POSITION_APPEND)
    ->applyToPalette('list', 'tl_content')
;

$GLOBALS['TL_DCA']['tl_content']['fields']['picker_pages'] = [
    'label' => ['Picker "pages" & more', ''],
    'inputType' => 'pageTree',
    'eval' => ['multiple' => true, 'fieldType' => 'checkbox', 'isSortable' => true, 'tl_class' => 'clr'],
];

$GLOBALS['TL_DCA']['tl_content']['fields']['picker_file'] = [
    'label' => ['Picker file', ''],
    'inputType' => 'fileTree',
    'eval' => ['fieldType' => 'radio', 'submitOnChange' => true, 'tl_class' => 'clr'],
];

$GLOBALS['TL_DCA']['tl_content']['fields']['picker_form'] = [
    'label' => ['Picker form', ''],
    'inputType' => 'picker',
    'eval' => ['context' => 'dc.tl_form', 'tl_class' => 'clr'],
];

$GLOBALS['TL_DCA']['tl_content']['fields']['picker_row_wizard'] = [
    'label' => ['Picker row wizard', ''],
    'inputType' => 'rowWizard',
    'fields' => [
        'page' => [
            'label' => ['Page', ''],
            'inputType' => 'pageTree',
            'eval' => ['fieldType' => 'radio'],
        ],
    ],
    'eval' => ['min' => 2, 'tl_class' => 'clr'],
];

PaletteManipulator::create()
    ->addField(['picker_pages', 'picker_file', 'picker_form', 'picker_row_wizard'], 'list_legend', PaletteManipulator::POSITION_APPEND)
    ->applyToPalette('list', 'tl_content')
;
