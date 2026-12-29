<?php

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

use Contao\Config;
use Contao\CoreBundle\EventListener\Widget\HttpUrlListener;
use Contao\DataContainer;
use Contao\DC_Table;
use Contao\System;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;

$GLOBALS['TL_DCA']['tl_member'] = array
(
	// Config
	'config' => array
	(
		'dataContainer'               => DC_Table::class,
		'enableVersioning'            => true,
		'onsubmit_callback' => array
		(
			array('tl_member', 'storeDateAdded')
		),
		'sql' => array
		(
			'keys' => array
			(
				'id' => 'primary',
				'tstamp' => 'index',
				'username' => 'unique',
				'email' => 'index',
				'login,disable,start,stop' => 'index'
			)
		)
	),

	// List
	'list' => array
	(
		'sorting' => array
		(
			'mode'                    => DataContainer::MODE_SORTABLE,
			'fields'                  => array('dateAdded'),
			'panelLayout'             => 'search,filter,sort,limit',
			'defaultSearchField'      => 'lastname'
		),
		'label' => array
		(
			'fields'                  => array('', 'firstname', 'lastname', 'username', 'dateAdded'),
			'showColumns'             => true,
			'label_callback'          => array('tl_member', 'addIcon')
		),
		'operations' => array
		(
			'-',
			'su' => array
			(
				'href'                => 'key=su',
				'icon'                => 'su.svg',
				'primary'             => true
			)
		)
	),

	// Palettes
	'palettes' => array
	(
		'__selector__'                => array('login', 'assignDir'),
		'default'                     => '{personal_legend},firstname,lastname,language,dateOfBirth,gender;{address_legend:hide},company,street,postal,city,state,country;{contact_legend},phone,mobile,email,website,fax;{groups_legend},groups;{login_legend},login;{homedir_legend:hide},assignDir;{account_legend},disable,start,stop',
	),

	// Sub-palettes
	'subpalettes' => array
	(
		'login'                       => 'username,password',
		'assignDir'                   => 'homeDir'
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
		'firstname' => array
		(
			'search'                  => true,
			'sorting'                 => true,
			'flag'                    => DataContainer::SORT_INITIAL_LETTER_BOTH,
			'inputType'               => 'text',
			'eval'                    => array('mandatory' => true, 'maxlength' => 255, 'feEditable' => true, 'feGroup' => 'personal', 'tl_class' => 'w50', 'autocomplete' => 'given-name'),
			'sql'                     => array('type' => 'string', 'length' => 255, 'default' => '')
		),
		'lastname' => array
		(
			'search'                  => true,
			'sorting'                 => true,
			'flag'                    => DataContainer::SORT_INITIAL_LETTER_BOTH,
			'inputType'               => 'text',
			'eval'                    => array('mandatory' => true, 'maxlength' => 255, 'feEditable' => true, 'feGroup' => 'personal', 'tl_class' => 'w50', 'autocomplete' => 'family-name'),
			'sql'                     => array('type' => 'string', 'length' => 255, 'default' => '')
		),
		'dateOfBirth' => array
		(
			'inputType'               => 'text',
			'eval'                    => array('rgxp' => 'date', 'datepicker' => true, 'feEditable' => true, 'feGroup' => 'personal', 'tl_class' => 'w25 wizard', 'autocomplete' => 'bday'),
			'sql'                     => array('type' => 'string', 'length' => 11, 'default' => '')
		),
		'gender' => array
		(
			'inputType'               => 'select',
			'options'                 => array('male', 'female', 'other'),
			'reference'               => &$GLOBALS['TL_LANG']['MSC'],
			'eval'                    => array('includeBlankOption' => true, 'feEditable' => true, 'feGroup' => 'personal', 'tl_class' => 'w25', 'autocomplete' => 'sex'),
			'sql'                     => array('type' => 'string', 'length' => 32, 'default' => '')
		),
		'company' => array
		(
			'search'                  => true,
			'sorting'                 => true,
			'flag'                    => DataContainer::SORT_INITIAL_LETTER_ASC,
			'inputType'               => 'text',
			'eval'                    => array('maxlength' => 255, 'feEditable' => true, 'feGroup' => 'address', 'tl_class' => 'w50', 'autocomplete' => 'organization'),
			'sql'                     => array('type' => 'string', 'length' => 255, 'default' => '')
		),
		'street' => array
		(
			'search'                  => true,
			'inputType'               => 'text',
			'eval'                    => array('maxlength' => 255, 'feEditable' => true, 'feGroup' => 'address', 'tl_class' => 'w50', 'autocomplete' => 'street-address'),
			'sql'                     => array('type' => 'string', 'length' => 255, 'default' => '')
		),
		'postal' => array
		(
			'search'                  => true,
			'inputType'               => 'text',
			'eval'                    => array('maxlength' => 32, 'feEditable' => true, 'feGroup' => 'address', 'tl_class' => 'w50', 'autocomplete' => 'postal-code'),
			'sql'                     => array('type' => 'string', 'length' => 32, 'default' => '')
		),
		'city' => array
		(
			'search'                  => true,
			'sorting'                 => true,
			'inputType'               => 'text',
			'eval'                    => array('maxlength' => 255, 'feEditable' => true, 'feGroup' => 'address', 'tl_class' => 'w50', 'autocomplete' => 'address-level2'),
			'sql'                     => array('type' => 'string', 'length' => 255, 'default' => '')
		),
		'state' => array
		(
			'sorting'                 => true,
			'inputType'               => 'text',
			'eval'                    => array('maxlength' => 64, 'feEditable' => true, 'feGroup' => 'address', 'tl_class' => 'w50', 'autocomplete' => 'address-level1'),
			'sql'                     => array('type' => 'string', 'length' => 64, 'default' => '')
		),
		'country' => array
		(
			'filter'                  => true,
			'sorting'                 => true,
			'inputType'               => 'select',
			'eval'                    => array('includeBlankOption' => true, 'chosen' => true, 'feEditable' => true, 'feGroup' => 'address', 'tl_class' => 'w50', 'autocomplete' => 'country'),
			'options_callback'        => static fn () => System::getContainer()->get('contao.intl.countries')->getCountries(),
			'sql'                     => array('type' => 'string', 'length' => 6, 'default' => '')
		),
		'phone' => array
		(
			'search'                  => true,
			'inputType'               => 'text',
			'eval'                    => array('maxlength' => 64, 'rgxp' => 'phone', 'feEditable' => true, 'feGroup' => 'contact', 'tl_class' => 'w50', 'autocomplete' => 'tel'),
			'sql'                     => array('type' => 'string', 'length' => 64, 'default' => '')
		),
		'mobile' => array
		(
			'search'                  => true,
			'inputType'               => 'text',
			'eval'                    => array('maxlength' => 64, 'rgxp' => 'phone', 'feEditable' => true, 'feGroup' => 'contact', 'tl_class' => 'w50', 'autocomplete' => 'mobile'),
			'sql'                     => array('type' => 'string', 'length' => 64, 'default' => '')
		),
		'fax' => array
		(
			'search'                  => true,
			'inputType'               => 'text',
			'eval'                    => array('maxlength' => 64, 'rgxp' => 'phone', 'feEditable' => true, 'feGroup' => 'contact', 'tl_class' => 'w50', 'autocomplete' => 'fax'),
			'sql'                     => array('type' => 'string', 'length' => 64, 'default' => '')
		),
		'email' => array
		(
			'search'                  => true,
			'inputType'               => 'text',
			'eval'                    => array('mandatory' => true, 'maxlength' => 255, 'rgxp' => 'email', 'unique' => true, 'feEditable' => true, 'feGroup' => 'contact', 'tl_class' => 'w50', 'autocomplete' => 'email'),
			'sql'                     => array('type' => 'string', 'length' => 255, 'default' => '')
		),
		'website' => array
		(
			'search'                  => true,
			'inputType'               => 'text',
			'eval'                    => array('rgxp' => HttpUrlListener::RGXP_NAME, 'maxlength' => 255, 'feEditable' => true, 'feGroup' => 'contact', 'tl_class' => 'w50', 'autocomplete' => 'url'),
			'sql'                     => array('type' => 'string', 'length' => 255, 'default' => '')
		),
		'language' => array
		(
			'filter'                  => true,
			'inputType'               => 'select',
			'eval'                    => array('includeBlankOption' => true, 'chosen' => true, 'feEditable' => true, 'feGroup' => 'personal', 'tl_class' => 'w50', 'autocomplete' => 'language'),
			'options_callback'        => static fn () => System::getContainer()->get('contao.intl.locales')->getLanguages(),
			'sql'                     => array('type' => 'string', 'length' => 64, 'default' => '')
		),
		'groups' => array
		(
			'filter'                  => true,
			'inputType'               => 'checkboxWizard',
			'foreignKey'              => 'tl_member_group.name',
			'eval'                    => array('multiple' => true, 'feEditable' => true, 'feGroup' => 'login'),
			'sql'                     => array('type' => 'blob', 'length' => AbstractMySQLPlatform::LENGTH_LIMIT_BLOB, 'notnull' => false),
			'relation'                => array('type' => 'belongsToMany', 'load' => 'lazy')
		),
		'login' => array
		(
			'filter'                  => true,
			'inputType'               => 'checkbox',
			'eval'                    => array('submitOnChange' => true),
			'sql'                     => array('type' => 'boolean', 'default' => false)
		),
		'username' => array
		(
			'search'                  => true,
			'sorting'                 => true,
			'flag'                    => DataContainer::SORT_INITIAL_LETTER_ASC,
			'inputType'               => 'text',
			'eval'                    => array('mandatory' => true, 'unique' => true, 'rgxp' => 'extnd', 'nospace' => true, 'maxlength' => 64, 'feEditable' => true, 'feGroup' => 'login', 'tl_class' => 'w50', 'autocapitalize' => 'off', 'autocomplete' => 'username'),
			'sql'                     => array('type' => 'string', 'length' => 64, 'notnull' => false, 'platformOptions' => array('collation' => 'utf8mb4_bin'))
		),
		'password' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['MSC']['password'],
			'inputType'               => 'password',
			'eval'                    => array('mandatory' => true, 'minlength' => Config::get('minPasswordLength'), 'feEditable' => true, 'feGroup' => 'login', 'tl_class' => 'w50'),
			'save_callback' => array
			(
				array('tl_member', 'setNewPassword')
			),
			'sql'                     => array('type' => 'string', 'length' => 255, 'default' => '')
		),
		'assignDir' => array
		(
			'inputType'               => 'checkbox',
			'eval'                    => array('submitOnChange' => true),
			'sql'                     => array('type' => 'boolean', 'default' => false)
		),
		'homeDir' => array
		(
			'inputType'               => 'fileTree',
			'eval'                    => array('fieldType' => 'radio', 'tl_class' => 'clr'),
			'sql'                     => array('type' => 'binary', 'length' => 16, 'fixed' => true, 'notnull' => false)
		),
		'disable' => array
		(
			'reverseToggle'           => true,
			'filter'                  => true,
			'inputType'               => 'checkbox',
			'sql'                     => array('type' => 'boolean', 'default' => false)
		),
		'start' => array
		(
			'inputType'               => 'text',
			'eval'                    => array('rgxp' => 'datim', 'datepicker' => true, 'tl_class' => 'w50 wizard'),
			'sql'                     => array('type' => 'string', 'length' => 10, 'default' => '', 'platformOptions' => array('collation' => 'ascii_bin'))
		),
		'stop' => array
		(
			'inputType'               => 'text',
			'eval'                    => array('rgxp' => 'datim', 'datepicker' => true, 'tl_class' => 'w50 wizard'),
			'sql'                     => array('type' => 'string', 'length' => 10, 'default' => '', 'platformOptions' => array('collation' => 'ascii_bin'))
		),
		'dateAdded' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['MSC']['dateAdded'],
			'default'                 => time(),
			'sorting'                 => true,
			'flag'                    => DataContainer::SORT_DAY_DESC,
			'eval'                    => array('rgxp' => 'datim', 'doNotCopy' => true),
			'sql'                     => array('type' => 'integer', 'unsigned' => true, 'default' => 0)
		),
		'lastLogin' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['MSC']['lastLogin'],
			'eval'                    => array('rgxp' => 'datim', 'doNotCopy' => true),
			'sql'                     => array('type' => 'integer', 'unsigned' => true, 'default' => 0)
		),
		'currentLogin' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['MSC']['currentLogin'],
			'sorting'                 => true,
			'flag'                    => DataContainer::SORT_DAY_DESC,
			'eval'                    => array('rgxp' => 'datim', 'doNotCopy' => true),
			'sql'                     => array('type' => 'integer', 'unsigned' => true, 'default' => 0)
		),
		'session' => array
		(
			'eval'                    => array('doNotShow' => true, 'doNotCopy' => true),
			'sql'                     => array('type' => 'blob', 'length' => AbstractMySQLPlatform::LENGTH_LIMIT_BLOB, 'notnull' => false)
		),
		'secret' => array
		(
			'eval'                    => array('doNotShow' => true, 'doNotCopy' => true),
			'sql'                     => array('type' => 'binary', 'length' => 128, 'fixed' => true, 'notnull' => false)
		),
		'useTwoFactor' => array
		(
			'eval'                    => array('isBoolean' => true, 'doNotCopy' => true, 'tl_class' => 'w50'),
			'sql'                     => array('type' => 'boolean', 'default' => false)
		),
		'backupCodes' => array
		(
			'eval'                    => array('doNotCopy' => true, 'doNotShow' => true),
			'sql'                     => array('type' => 'text', 'length' => AbstractMySQLPlatform::LENGTH_LIMIT_TEXT, 'notnull' => false)
		),
		'trustedTokenVersion' => array
		(
			'eval'                    => array('doNotCopy' => true, 'doNotShow' => true),
			'sql'                     => array('type' => 'integer', 'unsigned' => true, 'default' => 0)
		)
	)
);
