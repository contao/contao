<?php

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

use Contao\DataContainer;
use Contao\DC_Table;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;

$GLOBALS['TL_DCA']['tl_theme'] = array
(
	// Config
	'config' => array
	(
		'dataContainer'               => DC_Table::class,
		'ctable'                      => array('tl_module', 'tl_layout', 'tl_image_size', 'tl_content'),
		'notCopyable'                 => true,
		'enableVersioning'            => true,
		'sql' => array
		(
			'keys' => array
			(
				'id' => 'primary',
				'tstamp' => 'index'
			)
		)
	),

	// List
	'list' => array
	(
		'sorting' => array
		(
			'mode'                    => DataContainer::MODE_SORTABLE,
			'fields'                  => array('name'),
			'flag'                    => DataContainer::SORT_INITIAL_LETTER_ASC,
			'panelLayout'             => 'sort,search,limit',
			'defaultSearchField'      => 'name'
		),
		'label' => array
		(
			'fields'                  => array('name'),
			'format'                  => '%s',
			'label_callback'          => array('tl_theme', 'addPreviewImage')
		),
		'global_operations' => array
		(
			'all',
			'-',
			'importTheme' => array
			(
				'href'                => 'key=importTheme',
				'class'               => 'header_theme_import',
				'button_callback'     => array('tl_theme', 'importTheme'),
				'prefetch'            => true,
			),
			'store' => array
			(
				'href'                => 'https://themes.contao.org',
				'icon'                => 'store.svg',
				'attributes'          => 'target="_blank" rel="noreferrer noopener"'
			),
		),
		'operations' => array
		(
			'edit',
			'delete',
			'show',
			'versions',
			'-',
			'elements' => array
			(
				'href'                => 'table=tl_content',
				'prefetch'            => true,
				'icon'                => 'children.svg',
				'primary'             => true,
			),
			'modules' => array
			(
				'href'                => 'table=tl_module',
				'prefetch'            => true,
				'icon'                => 'modules.svg',
				'primary'             => true,
			),
			'layout' => array
			(
				'href'                => 'table=tl_layout',
				'prefetch'            => true,
				'icon'                => 'layout.svg',
				'primary'             => true,
			),
			'imageSizes' => array
			(
				'href'                => 'table=tl_image_size',
				'prefetch'            => true,
				'icon'                => 'sizes.svg',
				'primary'             => true,
			),
			'-',
			'exportTheme' => array
			(
				'href'                => 'key=exportTheme',
				'method'              => 'GET',
				'icon'                => 'theme_export.svg',
				'button_callback'     => array('tl_theme', 'exportTheme'),
				'attributes'          => 'data-turbo="false"',
				'prefetch'            => false,
			)
		)
	),

	// Palettes
	'palettes' => array
	(
		'default'                     => '{title_legend},name,author;{config_legend},folders,screenshot,templates;{vars_legend},vars'
	),

	// Fields
	'fields' => array
	(
		'id' => array
		(
			'sql'                     => array('type' => 'integer', 'unsigned' => true, 'autoincrement' => true)
		),
		'tstamp' => array
		(
			'sql'                     => array('type' => 'integer', 'unsigned' => true, 'default' => 0)
		),
		'name' => array
		(
			'inputType'               => 'text',
			'sorting'                 => true,
			'flag'                    => DataContainer::SORT_INITIAL_LETTER_ASC,
			'search'                  => true,
			'eval'                    => array('mandatory' => true, 'unique' => true, 'maxlength' => 128, 'tl_class' => 'w50'),
			'sql'                     => array('type' => 'string', 'length' => 128, 'default' => '')
		),
		'author' => array
		(
			'inputType'               => 'text',
			'sorting'                 => true,
			'flag'                    => DataContainer::SORT_ASC,
			'search'                  => true,
			'backendSearch' 		  => false,
			'eval'                    => array('mandatory' => true, 'maxlength' => 128, 'tl_class' => 'w50'),
			'sql'                     => array('type' => 'string', 'length' => 128, 'default' => '')
		),
		'folders' => array
		(
			'inputType'               => 'fileTree',
			'eval'                    => array('multiple' => true, 'fieldType' => 'checkbox'),
			'sql'                     => array('type' => 'blob', 'length' => AbstractMySQLPlatform::LENGTH_LIMIT_BLOB, 'notnull' => false)
		),
		'screenshot' => array
		(
			'inputType'               => 'fileTree',
			'eval'                    => array('fieldType' => 'radio', 'filesOnly' => true, 'isGallery' => true, 'extensions' => '%contao.image.valid_extensions%'),
			'sql'                     => array('type' => 'binary', 'length' => 16, 'fixed' => true, 'notnull' => false)
		),
		'templates' => array
		(
			'inputType'               => 'select',
			'options_callback'        => array('tl_theme', 'getTemplateFolders'),
			'eval'                    => array('includeBlankOption' => true, 'tl_class' => 'w50 clr'),
			'sql'                     => array('type' => 'string', 'length' => 255, 'default' => '')
		)
	)
);
