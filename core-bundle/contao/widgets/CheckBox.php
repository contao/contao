<?php

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao;

/**
 * Provide methods to handle check boxes.
 *
 * @property array   $options
 * @property array   $unknownOption
 * @property boolean $multiple
 * @property boolean $collapseUncheckedGroups
 */
class CheckBox extends Widget
{
	/**
	 * Submit user input
	 * @var boolean
	 */
	protected $blnSubmitInput = true;

	/**
	 * Template
	 * @var string
	 */
	protected $strTemplate = 'be_widget_chk';

	/**
	 * @param array $arrAttributes
	 */
	public function __construct($arrAttributes=null)
	{
		parent::__construct($arrAttributes);

		$this->preserveTags = true;
	}

	/**
	 * Add specific attributes
	 *
	 * @param string $strKey
	 * @param mixed  $varValue
	 */
	public function __set($strKey, $varValue)
	{
		if ($strKey == 'options')
		{
			$this->arrOptions = StringUtil::deserialize($varValue, true);
		}
		else
		{
			parent::__set($strKey, $varValue);
		}
	}

	/**
	 * Check for a valid option (see #4383)
	 */
	public function validate()
	{
		$varValue = $this->getPost($this->strName);

		if (!empty($varValue) && !$this->isValidOption($varValue))
		{
			$this->addError($GLOBALS['TL_LANG']['ERR']['invalid']);
		}

		parent::validate();
	}

	/**
	 * Check whether an input is one of the given options
	 *
	 * @param mixed $varInput The input string or array
	 *
	 * @return boolean True if the selected option exists
	 */
	protected function isValidOption($varInput)
	{
		$arrOptions = $this->arrOptions;

		if (\is_array($this->unknownOption))
		{
			foreach ($this->unknownOption as $v)
			{
				$this->arrOptions[] = array('value'=>$v);
			}
		}

		$blnIsValid = parent::isValidOption($varInput);
		$this->arrOptions = $arrOptions;

		return $blnIsValid;
	}

	/**
	 * Generate the widget and return it as string
	 *
	 * @return string
	 */
	public function generate()
	{
		$arrOptions = array();

		if (!$this->multiple && \count($this->arrOptions) > 1)
		{
			$this->arrOptions = array($this->arrOptions[0]);
		}

		// The "required" attribute only makes sense for single checkboxes
		if ($this->mandatory && !$this->multiple)
		{
			$this->arrAttributes['required'] = 'required';
		}

		$objSessionBag = System::getContainer()->get('request_stack')->getSession()->getBag('contao_backend');
		$state = $objSessionBag->get('checkbox_groups');

		// Toggle the checkbox group
		if (Input::get('cbc'))
		{
			$state[Input::get('cbc')] = (isset($state[Input::get('cbc')]) && $state[Input::get('cbc')] == 1) ? 0 : 1;
			$objSessionBag->set('checkbox_groups', $state);
			$this->redirect(preg_replace('/(&(amp;)?|\?)cbc=[^& ]*/i', '', Environment::get('requestUri')));
		}

		$blnFirst = true;
		$blnLegacy = (new \ReflectionMethod($this, 'generateCheckbox'))->class !== self::class;
		$arrAllOptions = $this->arrOptions;

		// Add unknown options, so they are not lost when saving the record (see #920)
		if (\is_array($this->unknownOption))
		{
			foreach ($this->unknownOption as $val)
			{
				$arrAllOptions[] = array('value' => $val, 'label' => \sprintf($GLOBALS['TL_LANG']['MSC']['unknownOption'], $val));
			}
		}

		if ($blnLegacy)
		{
			trigger_deprecation('contao/core-bundle', '6.1', 'Overriding "%s::generateCheckbox()" is deprecated and will no longer work in Contao 7. Override the "@Contao/backend/widget/_checkbox.html.twig" template instead.', self::class);
		}

		foreach ($arrAllOptions as $i=>$arrOption)
		{
			// Single dimension array
			if (is_numeric($i))
			{
				$arrOptions[] = $blnLegacy ? array('html' => $this->generateCheckbox($arrOption, $i)) : $this->prepareOption($arrOption, $i);
				continue;
			}

			$id = 'cbc_' . $this->strId . '_' . StringUtil::standardize($i);

			$blnIsOpen = ($state[$id] ?? null) || ($this->collapseUncheckedGroups && $blnFirst && empty($this->varValue));

			if (!$blnIsOpen && $this->collapseUncheckedGroups && !isset($state[$id]))
			{
				foreach ($arrOption as $v)
				{
					if ($this->isChecked($v))
					{
						$blnIsOpen = true;
						break;
					}
				}
			}

			$arrGroupOptions = array();

			// Multidimensional array
			foreach ($arrOption as $k=>$v)
			{
				$arrGroupOptions[] = $blnLegacy ? array('html' => $this->generateCheckbox($v, StringUtil::standardize($i) . '_' . $k)) : $this->prepareOption($v, StringUtil::standardize($i) . '_' . $k);
			}

			$arrOptions[] = array(
				'id' => $id,
				'label' => $i,
				'href' => Backend::addToUrl('cbc=' . $id),
				'first' => $blnFirst,
				'open' => $blnIsOpen,
				'options' => $arrGroupOptions,
			);

			$blnFirst = false;
		}

		return System::getContainer()->get('twig')->render('@Contao/backend/widget/checkbox.html.twig', array(
			'id' => $this->strId,
			'class' => $this->strClass,
			'mandatory' => $this->mandatory,
			'multiple' => $this->multiple,
			'label' => $this->strLabel,
			'xlabel' => $this->xlabel,
			'name' => $this->strName,
			'options' => $arrOptions,
			'check_all' => $this->multiple && $arrOptions && $blnFirst,
			'onclick' => $this->onclick,
			'attributes' => $this->getAttribute('data-action'),
			'wizard' => $this->wizard,
		));
	}

	/**
	 * Generate a checkbox and return it as string
	 *
	 * @param array   $arrOption
	 * @param integer $i
	 *
	 * @return string
	 *
	 * @deprecated Deprecated since Contao 6.1, to be removed in Contao 7;
	 *             override the "@Contao/backend/widget/_checkbox.html.twig" template instead.
	 */
	protected function generateCheckbox($arrOption, $i)
	{
		trigger_deprecation('contao/core-bundle', '6.1', 'Using "%s()" is deprecated and will no longer work in Contao 7. Override the "@Contao/backend/widget/_checkbox.html.twig" template instead.', __METHOD__);

		return System::getContainer()->get('twig')->render('@Contao/backend/widget/_checkbox.html.twig', array(
			'option' => $this->prepareOption($arrOption, $i),
			'name' => $this->strName,
			'multiple' => $this->multiple,
			'mandatory' => $this->mandatory,
			'xlabel' => $this->xlabel,
		));
	}

	private function prepareOption($arrOption, $i): array
	{
		return array(
			'id' => 'opt_' . $this->strId . '_' . $i,
			'value' => $this->multiple ? self::decodedValue($arrOption['value']) : 1,
			'label' => System::getContainer()->get('contao.html_sanitizer')->sanitizeFor('label', $arrOption['label'] ?? ''),
			'checked' => (bool) $this->isChecked($arrOption),
			'attributes' => $this->getAttributes(),
		);
	}
}
