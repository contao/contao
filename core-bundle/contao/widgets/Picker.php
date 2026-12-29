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
 * Provide methods to handle input field "picker".
 */
class Picker extends Widget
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
	 * Return an array if the "multiple" attribute is set
	 *
	 * @param mixed $varInput
	 *
	 * @return mixed
	 */
	protected function validator($varInput)
	{
		if ($this->hasErrors())
		{
			return '';
		}

		// Return the value as usual
		if (!$varInput)
		{
			if ($this->mandatory)
			{
				$this->addError(\sprintf($GLOBALS['TL_LANG']['ERR']['mandatory'], $this->strLabel));
			}

			return '';
		}

		if (!str_contains($varInput, ','))
		{
			return $this->multiple ? array((int) $varInput) : (int) $varInput;
		}

		$arrValue = array_filter(explode(',', $varInput));

		return $this->multiple ? $arrValue : $arrValue[0];
	}

	/**
	 * Generate the widget and return it as string
	 *
	 * @return string
	 */
	public function generate()
	{
		$strRelatedTable = $this->getRelatedTable();
		$strContext = $this->context ?: 'dc.' . $strRelatedTable;
		$arrValues = $this->generateValues();
		$arrSet = array_keys($arrValues);

		$arrColumns = array();

		if (($GLOBALS['TL_DCA'][$strRelatedTable]['list']['label']['showColumns'] ?? null) && !empty($arrValues))
		{
			System::loadLanguageFile($strRelatedTable);

			foreach ($GLOBALS['TL_DCA'][$strRelatedTable]['list']['label']['fields'] as $field)
			{
				$name = explode(':', $field, 2)[0];
				$label = $GLOBALS['TL_DCA'][$strRelatedTable]['fields'][$name]['label'] ?? '';

				$arrColumns[] = array(
					'name' => $name,
					'field' => $field,
					'label' => \is_array($label) ? $label[0] : $label,
				);
			}
		}

		$pickerBuilder = System::getContainer()->get('contao.picker.builder');

		return System::getContainer()->get('twig')->render('@Contao/backend/widget/picker.html.twig', array(
			'id' => $this->strId,
			'name' => $this->strName,
			'value' => implode(',', $arrSet),
			'values' => $arrValues,
			'columns' => $arrColumns,
			'onchange' => $this->onchange,
			'attributes' => $this->getAttribute('data-action'),
			'sortable' => $this->isSortable,
			'title' => $GLOBALS['TL_DCA'][$this->strTable]['fields'][$this->strField]['label'][0] ?? '',
			'picker_url' => $pickerBuilder->supportsContext($strContext) ? $pickerBuilder->getUrl($strContext, $this->getPickerUrlExtras($arrValues)) : null,
			'button_id' => 'picker_' . $this->strName,
			'reload_action' => 'reloadPicker',
		));
	}

	protected function generateValues(): array
	{
		$strRelatedTable = $this->getRelatedTable();

		if (!$strRelatedTable)
		{
			return array_combine((array) $this->varValue, (array) $this->varValue);
		}

		Controller::loadDataContainer($strRelatedTable);

		$arrValues = array();

		if (!empty($this->varValue))
		{
			$strIdList = implode(',', array_map('intval', (array) $this->varValue));
			$objRows = Database::getInstance()->execute("SELECT * FROM $strRelatedTable WHERE id IN ($strIdList) ORDER BY FIND_IN_SET(id, '$strIdList')");

			if ($objRows->numRows)
			{
				$dataContainer = DataContainer::getDriverForTable($strRelatedTable);

				$dc = (new \ReflectionClass($dataContainer))->newInstanceWithoutConstructor();
				$dc->strTable = $strRelatedTable;

				while ($objRows->next())
				{
					$dc->id = $objRows->id;
					$dc->activeRecord = $objRows;

					$arrValues[$objRows->id] = $this->renderLabel($objRows->row(), $dc);
				}
			}
		}

		return $arrValues;
	}

	protected function renderLabel(array $arrRow, DataContainer $dc)
	{
		$mode = $GLOBALS['TL_DCA'][$dc->table]['list']['sorting']['mode'] ?? DataContainer::MODE_SORTED;

		$label = $dc->generateRecordLabel($arrRow, $dc->table);

		if ($GLOBALS['TL_DCA'][$dc->table]['list']['sorting']['renderAsGrid'] ?? null)
		{
			$label = \is_array($label) ? $label : array('', $label);
			$label = '<div class="cte_type ' . ($label[2] ?? '') . '">' . $label[0] . '</div><div class="cte_content"><div class="cte_preview">' . ($label[1] ?? '') . '</div></div>';
		}

		return $label ?: $arrRow['id'] ?? '';
	}

	protected function getRelatedTable(): string
	{
		if (str_starts_with($this->context ?? '', 'dc.'))
		{
			return substr($this->context, 3);
		}

		$arrRelations = DcaExtractor::getInstance($this->strTable)->getRelations();

		return (string) ($arrRelations[$this->strField]['table'] ?? '');
	}

	/**
	 * Return the extra parameters for the picker URL
	 *
	 * @param array $values
	 *
	 * @return array
	 */
	protected function getPickerUrlExtras($values = array())
	{
		$extras = array();
		$extras['fieldType'] = $this->multiple ? 'checkbox' : 'radio';
		$extras['source'] = $this->strTable . '.' . $this->currentRecord;

		if (\is_array($this->rootNodes))
		{
			$extras['rootNodes'] = array_values($this->rootNodes);
		}

		return $extras;
	}
}
