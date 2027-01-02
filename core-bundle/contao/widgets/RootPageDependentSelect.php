<?php

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao;

use Contao\CoreBundle\Framework\ContaoFramework;
use Twig\Markup;

class RootPageDependentSelect extends SelectMenu
{
	public function generate(): string
	{
		/** @var ContaoFramework $framework */
		$framework = System::getContainer()->get('contao.framework');
		$translator = System::getContainer()->get('translator');

		$fields = array();
		$originalLabel = $this->strLabel;
		$rootPages = $framework->getAdapter(PageModel::class)->findByType('root', array('order' => 'sorting'));
		$wizard = StringUtil::deserialize($this->wizard);
		$name = $this->arrAttributes['strField'] ?? 'rootPageDependentModules';

		$this->blankOptionLabel = $translator->trans(\sprintf('tl_module.%sBlankOptionLabel', $name), array(), 'contao_tl_module');

		foreach ($rootPages as $rootPage)
		{
			$this->arrOptions[0]['label'] = \sprintf($this->blankOptionLabel, $rootPage->title, $rootPage->dns);
			$this->strLabel = $rootPage->title;

			$fields[] = array(
				'root_page' => $rootPage->id,
				'options' => $this->getOptions($rootPage),
				'attributes' => $this->getAttributes(),
				'wizard' => $wizard[$rootPage->id] ?? '',
			);
		}

		$this->strLabel = $originalLabel;

		return System::getContainer()->get('twig')->render('@Contao/backend/widget/root_page_dependent_select.html.twig', array(
			'id' => $this->strId,
			'class' => $this->strClass,
			'name' => $this->strName,
			'fields' => $fields,
		));
	}

	protected function isSelected($arrOption): string
	{
		if (empty($this->varValue) && !Input::isPost() && ($arrOption['default'] ?? null))
		{
			return ' selected';
		}

		return static::optionSelected($arrOption['value'] ?? null, $this->varValue[$arrOption['index']] ?? null);
	}

	private function getOptions(PageModel $rootPage): array
	{
		$options = array();

		foreach ($this->arrOptions as $key => $option)
		{
			if (isset($option['value']))
			{
				$options[] = $this->prepareOption($option, $rootPage);
			}
			else
			{
				$options[] = array('label' => $key, 'options' => array_map(fn ($optgroup) => $this->prepareOption($optgroup, $rootPage), $option));
			}
		}

		return $options;
	}

	private function prepareOption(array $option, PageModel $rootPage): array
	{
		$option['index'] = $rootPage->id;
		$selected = (bool) $this->isSelected($option);

		if ($selected)
		{
			$option['label'] = \sprintf('%s <span class="label-info">[%s]</span>', $option['label'], StringUtil::specialchars($rootPage->title));
		}

		return array(
			'value' => self::decodedValue($option['value']),
			'label' => new Markup(System::getContainer()->get('contao.html_sanitizer')->sanitizeFor('option', $option['label']), 'UTF-8'),
			'selected' => $selected,
		);
	}
}
