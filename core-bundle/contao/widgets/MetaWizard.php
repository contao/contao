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
			if ($k != 'language')
			{
				if (!empty($v['link']))
				{
					$v['link'] = StringUtil::specialcharsUrl($v['link']);
				}

				foreach ($v as $kk => $vv)
				{
					$rgxp = $this->metaFields[$kk]['rgxp'] ?? null;

					if ($rgxp && !preg_match($rgxp, $vv))
					{
						$lang = LocaleUtil::formatAsLocale($k);
						$langTrans = System::getContainer()->get('contao.intl.locales')->getDisplayNames(array($lang))[$lang];
						$fieldLabel = $GLOBALS['TL_LANG']['MSC']['aw_' . $kk];

						$errorMsg = isset($this->metaFields[$kk]['rgxpErrMsg'])
							? \sprintf($this->metaFields[$kk]['rgxpErrMsg'], $fieldLabel, $langTrans, $rgxp)
							: \sprintf($GLOBALS['TL_LANG']['tl_files']['metaRgxpError'], $fieldLabel, $langTrans, $rgxp);

						$this->addError($errorMsg);
						$this->arrFieldErrors[$lang][$kk] = true;
					}

					if ($this->metaFields[$kk]['basicEntities'] ?? false)
					{
						$v[$kk] = StringUtil::restoreBasicEntities($vv, $this->metaFields[$kk]['allowHtml'] ?? $this->allowHtml);
					}
				}

				$varInput[$k] = array_map('trim', $v);
			}
			else
			{
				if ($v)
				{
					// Take the fields from the DCA (see #4327)
					$varInput[$v] = array_combine(array_keys($this->metaFields), array_fill(0, \count($this->metaFields), ''));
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

		// Add the existing entries
		$languages = System::getContainer()->get('contao.intl.locales')->getDisplayNames(array_map('strval', array_keys($this->varValue)));
		$items = array();

		// Add the input fields
		foreach ($this->varValue as $lang=>$meta)
		{
			$fields = array();

			// Take the fields from the DCA (see #4327)
			foreach ($this->metaFields as $field=>$fieldConfig)
			{
				if (($meta[$field] ?? null) && ($fieldConfig['basicEntities'] ?? false))
				{
					$meta[$field] = StringUtil::convertBasicEntities($meta[$field], $fieldConfig['allowHtml'] ?? $this->allowHtml);
				}

				$id = $this->strId . '_' . $field . '_' . $count;
				$wizard = '';

				// DCA picker
				if (isset($fieldConfig['dcaPicker']) && (\is_array($fieldConfig['dcaPicker']) || $fieldConfig['dcaPicker'] === true))
				{
					$wizard = Backend::getDcaPickerWizard($fieldConfig['dcaPicker'], $this->strTable, $this->strField, $id);
				}

				$fields[] = array(
					'id' => $id,
					'name' => $field,
					'type' => $fieldConfig['type'] ?? 'text',
					'label' => $GLOBALS['TL_LANG']['MSC']['aw_' . $field],
					'value' => self::decodedValue($meta[$field] ?? ''),
					'has_error' => isset($this->arrFieldErrors[$lang][$field]),
					'attributes' => $fieldConfig['attributes'] ?? '',
					'wizard' => $wizard,
				);
			}

			$items[$lang] = array('label' => $languages[$lang] ?? $lang, 'fields' => $fields);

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

		return System::getContainer()->get('twig')->render('@Contao/backend/widget/meta_wizard.html.twig', array(
			'id' => $this->strId,
			'items' => $items,
		));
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
}
