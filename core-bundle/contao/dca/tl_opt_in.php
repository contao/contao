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

$GLOBALS['TL_DCA']['tl_opt_in'] = array
(
	// Config
	'config' => array
	(
		'dataContainer'               => DC_Table::class,
		'closed'                      => true,
		'notEditable'                 => true,
		'notCopyable'                 => true,
		'notDeletable'                => true,
		'backendSearchIgnore'         => true,
		'onshow_callback' => array
		(
			array('tl_opt_in', 'showRelatedRecords')
		),
		'sql' => array
		(
			'keys' => array
			(
				'id' => 'primary',
				'tstamp' => 'index',
				'token' => 'unique',
				'removeOn,confirmedOn' => 'index'
			)
		)
	),

	// List
	'list'  => array
	(
		'sorting' => array
		(
			'mode'                    => DataContainer::MODE_SORTABLE,
			'fields'                  => array('createdOn DESC'),
			'panelLayout'             => 'search,filter,sort,limit',
			'defaultSearchField'      => 'email'
		),
		'label' => array
		(
			'fields'                  => array('token', 'email', 'createdOn', 'confirmedOn', 'removeOn'),
			'showColumns'             => true,
		),
		'operations' => array
		(
			'resend' => array
			(
				'href'                => 'key=resend',
				'icon'                => 'resend.svg',
				'button_callback'     => array('tl_opt_in', 'resendButton'),
				'method'              => 'POST',
			),
			'show'
		)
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
		'token' => array
		(
			'search'                  => true,
			'sql'                     => array('type' => 'string', 'length' => 24, 'default' => '')
		),
		'createdOn' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['MSC']['createdOn'],
			'filter'                  => true,
			'sorting'                 => true,
			'flag'                    => DataContainer::SORT_DAY_DESC,
			'eval'                    => array('rgxp' => 'datim'),
			'sql'                     => array('type' => 'integer', 'unsigned' => true, 'default' => 0)
		),
		'confirmedOn' => array
		(
			'filter'                  => true,
			'sorting'                 => true,
			'flag'                    => DataContainer::SORT_DAY_DESC,
			'eval'                    => array('rgxp' => 'datim'),
			'sql'                     => array('type' => 'integer', 'unsigned' => true, 'default' => 0)
		),
		'removeOn' => array
		(
			'filter'                  => true,
			'sorting'                 => true,
			'flag'                    => DataContainer::SORT_DAY_DESC,
			'eval'                    => array('rgxp' => 'datim'),
			'sql'                     => array('type' => 'integer', 'unsigned' => true, 'default' => 0)
		),
		'invalidatedThrough' => array
		(
			'search'                  => true,
			'sql'                     => array('type' => 'string', 'length' => 24, 'default' => '')
		),
		'email' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['MSC']['emailAddress'],
			'search'                  => true,
			'sorting'                 => true,
			'eval'                    => array('rgxp' => 'email'),
			'sql'                     => array('type' => 'string', 'length' => 255, 'default' => '')
		),
		'emailSubject' => array
		(
			'search'                  => true,
			'sql'                     => array('type' => 'string', 'length' => 255, 'default' => '')
		),
		'emailText' => array
		(
			'search'                  => true,
			'sql'                     => array('type' => 'text', 'length' => AbstractMySQLPlatform::LENGTH_LIMIT_TEXT, 'notnull' => false)
		)
	)
);
