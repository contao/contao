<?php

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao;

use Contao\CoreBundle\Util\LocaleUtil;

/**
 * Provide methods to handle file meta information.
 *
 * @property array $metaFields
 */
class MetaWizard extends Widget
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
	protected $strTemplate = 'be_widget';

	/**
	 * @var array
	 */
	private $arrFieldErrors = array();

	/**
	 * Set an object property
	 *
	 * @param string $strKey   The property name
	 * @param mixed  $varValue The property value
	 */
	public function __set($strKey, $varValue)
	{
		if ($strKey == 'metaFields')
		{
			if (!ArrayUtil::isAssoc($varValue))
			{
				$varValue = array_combine($varValue, array_fill(0, \count($varValue), ''));
			}

			foreach ($varValue as $strArrKey => $varArrValue)
			{
				if (!\is_array($varArrValue))
				{
					$varValue[$strArrKey] = array('attributes' => $varArrValue);
				}
			}

			$this->arrConfiguration['metaFields'] = $varValue;
		}
		else
		{
			parent::__set($strKey, $varValue);
		}
	}

	/**
	 * Trim the values and add new languages if necessary
	 *
	 * @param mixed $varInput
	 *
	 * @return mixed
	 */
	public function validator($varInput)
	{
		if (!\is_array($varInput))
		{
			return null; // see #382
		}

		foreach ($varInput as $k=>$v)
		{
			if ($this->strTable === 'tl_files' && ($k === 'language' ? !\is_string($v) : !\is_array($v)))
			{
				$this->addError($GLOBALS['TL_LANG']['ERR']['invalid']);
				unset($varInput[$k]);

				continue;
			}

			if ($k != 'language')
			{
				$varInput[$k] = $this->normalizeFields($k, $v);
			}
			else
			{
				if ($v)
				{
					// Take the fields from the DCA (see #4327)
					$varInput[$v] ??= array_fill_keys(array_keys($this->metaFields), '');
				}

				unset($varInput[$k]);
			}
		}

		// Remove empty locales (see #7569)
		$varInput = array_filter($varInput, static function ($localeArray) {
			return array_filter($localeArray, static fn ($value) => !empty($value));
		});

		// Sort the metadata by key (see #3818)
		ksort($varInput);

		if ($this->strTable === 'tl_files')
		{
			$this->validateFields($varInput);
		}

		return $varInput;
	}

	/**
	 * Generate the widget and return it as string
	 *
	 * @return string
	 */
	public function generate()
	{
		if (!\is_array($this->varValue))
		{
			$this->varValue = array();
		}

		$count = 0;

		// Only show the root page languages plus their primary language (see #7112, #7667, #7569)
		$objRootLangs = Database::getInstance()->query("SELECT language FROM tl_page WHERE type='root' AND language!=''");
		$existing = $objRootLangs->fetchEach('language');
		$existing = array_unique(array_merge($existing, array_map(static fn ($locale) => LocaleUtil::getPrimaryLanguage($locale), $existing)));

		foreach ($existing as $lang)
		{
			$lang = LocaleUtil::formatAsLocale($lang);

			if (!isset($this->varValue[$lang]))
			{
				$this->varValue[$lang] = array();
			}
		}

		// No languages defined in the root pages
		if (empty($this->varValue) || !\is_array($this->varValue))
		{
			return '<p class="tl_info">' . $GLOBALS['TL_LANG']['MSC']['metaNoLanguages'] . '</p>';
		}

		// Add the existing entries
		$languages = System::getContainer()->get('contao.intl.locales')->getDisplayNames(array_map('strval', array_keys($this->varValue)));
		$items = array();

		// Add the input fields
		foreach ($this->varValue as $lang=>$meta)
		{
			$item = '<li data-language="' . $lang . '" data-controller="contao--metawizard"><span class="lang">' . StringUtil::specialchars($languages[$lang] ?? $lang) . ' <button type="button" data-action="contao--metawizard#delete:prevent">' . Image::getHtml('delete.svg', $GLOBALS['TL_LANG']['MSC']['delete']) . '</button></span>';

			// Take the fields from the DCA (see #4327)
			foreach ($this->metaFields as $field=>$fieldConfig)
			{
				$item .= '<label' . (isset($this->arrFieldErrors[$lang][$field]) ? ' class="error"' : '') . ' for="ctrl_' . $this->strId . '_' . $field . '_' . $count . '">' . $GLOBALS['TL_LANG']['MSC']['aw_' . $field] . '</label>';

				if (($meta[$field] ?? null) && ($fieldConfig['basicEntities'] ?? false))
				{
					$meta[$field] = StringUtil::convertBasicEntities($meta[$field], $fieldConfig['allowHtml'] ?? $this->allowHtml);
				}

				if (isset($fieldConfig['type']) && 'textarea' === $fieldConfig['type'])
				{
					$item .= '<textarea name="' . $this->strId . '[' . $lang . '][' . $field . ']" id="ctrl_' . $this->strId . '_' . $field . '_' . $count . '" class="tl_textarea"' . (!empty($fieldConfig['attributes']) ? ' ' . $fieldConfig['attributes'] : '') . ' data-controller="contao--textarea-autogrow" data-contao--metawizard-target="input">' . self::specialcharsValue($meta[$field] ?? '') . '</textarea>';
				}
				else
				{
					$item .= '<input type="text" name="' . $this->strId . '[' . $lang . '][' . $field . ']" id="ctrl_' . $this->strId . '_' . $field . '_' . $count . '" class="tl_text" value="' . self::specialcharsValue($meta[$field] ?? '') . '"' . (!empty($fieldConfig['attributes']) ? ' ' . $fieldConfig['attributes'] : '') . '  data-contao--metawizard-target="input">';
				}

				// DCA picker
				if (isset($fieldConfig['dcaPicker']) && (\is_array($fieldConfig['dcaPicker']) || $fieldConfig['dcaPicker'] === true))
				{
					$item .= Backend::getDcaPickerWizard($fieldConfig['dcaPicker'], $this->strTable, $this->strField, $this->strId . '_' . $field . '_' . $count);
				}

				$item .= '<br>';
			}

			$item .= '</li>';

			$items[$lang] = $item;

			++$count;
		}

		$currentLanguage = LocaleUtil::formatAsLocale(System::getContainer()->get('translator')->getLocale());

		// Sort the items by language name with the user language on top (see #3818)
		uksort($items, static function ($a, $b) use ($languages, $currentLanguage) {
			if ($currentLanguage === $a)
			{
				return -1;
			}

			if ($currentLanguage === $b)
			{
				return 1;
			}

			return ($languages[$a] ?? $a) <=> ($languages[$b] ?? $b);
		});

		return '<ul id="ctrl_' . $this->strId . '" class="tl_metawizard dcapicker">' . implode('', $items) . '</ul>';
	}

	protected function getPost($strKey): mixed
	{
		$varValue = parent::getPost($strKey);

		$arrHtmlFields = array_filter($this->metaFields, static fn ($c) => $c['allowHtml'] ?? false);

		if (!$arrHtmlFields || $this->allowHtml || !\is_array($varValue) || \is_callable($this->inputCallback))
		{
			return $varValue;
		}

		foreach ($varValue as $lang => $meta)
		{
			if (\is_array($meta))
			{
				foreach (array_intersect_key($meta, $arrHtmlFields) as $field => $v)
				{
					$varValue[$lang][$field] = Input::encodeInputRecursive($v, InputEncodingMode::sanitizeHtml, false);
				}
			}
		}

		return $varValue;
	}

	private function normalizeFields(string $locale, array $fields): array
	{
		if (!empty($fields['link']) && \is_string($fields['link']))
		{
			$fields['link'] = StringUtil::specialcharsUrl($fields['link']);
		}

		foreach ($fields as $field => $value)
		{
			if ($this->strTable === 'tl_files' && !\is_string($value))
			{
				$this->addError($GLOBALS['TL_LANG']['ERR']['invalid']);
				unset($fields[$field]);

				continue;
			}

			$rgxp = $this->metaFields[$field]['rgxp'] ?? null;

			if ($this->strTable !== 'tl_files' && $rgxp && !preg_match($rgxp, $value))
			{
				$lang = LocaleUtil::formatAsLocale($locale);
				$langTrans = System::getContainer()->get('contao.intl.locales')->getDisplayNames(array($lang))[$lang];
				$fieldLabel = $GLOBALS['TL_LANG']['MSC']['aw_' . $field] ?? $field;

				$errorMsg = isset($this->metaFields[$field]['rgxpErrMsg'])
					? \sprintf($this->metaFields[$field]['rgxpErrMsg'], $fieldLabel, $langTrans, $rgxp)
					: \sprintf($GLOBALS['TL_LANG']['tl_files']['metaRgxpError'], $fieldLabel, $langTrans, $rgxp);

				$this->addError($errorMsg);
				$this->arrFieldErrors[$lang][$field] = true;
			}

			if ($this->metaFields[$field]['basicEntities'] ?? false)
			{
				$fields[$field] = StringUtil::restoreBasicEntities($value, $this->metaFields[$field]['allowHtml'] ?? $this->allowHtml);
			}
		}

		return array_map('trim', $fields);
	}

	private function validateFields(array $localized): void
	{
		$violations = System::getContainer()->get('contao.filesystem.meta_wizard_validator')->validate(
			$this->objDca->activeRecord->path ?? '',
			\is_array($this->varValue) ? $this->varValue : array(),
			$localized
		);

		foreach ($violations as $violation)
		{
			$this->addError((string) $violation->getMessage());

			// Extension validators can report errors for the whole update
			if (!preg_match('/^\[([^\]]+)\]\[([^\]]+)\]$/D', $violation->getPropertyPath(), $matches))
			{
				continue;
			}

			list(, $locale, $field) = $matches;
			$this->arrFieldErrors[LocaleUtil::formatAsLocale($locale)][$field] = true;
		}
	}
}
