<?php

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

use Contao\Backend;
use Contao\CoreBundle\DataContainer\DataContainerOperation;
use Contao\CoreBundle\DataContainer\RecordLabel;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\FilesModel;
use Contao\Folder;
use Contao\Image;
use Contao\System;

/**
 * Provide miscellaneous methods that are used by the data configuration array.
 *
 * @internal
 */
class tl_theme extends Backend
{
	/**
	 * Add an image to each record
	 *
	 * @param array  $row
	 * @param string $label
	 *
	 * @return RecordLabel
	 */
	public function addPreviewImage($row, $label)
	{
		if ($row['screenshot'])
		{
			$objFile = FilesModel::findByUuid($row['screenshot']);
			$projectDir = System::getContainer()->getParameter('kernel.project_dir');

			if ($objFile !== null && file_exists($projectDir . '/' . $objFile->path))
			{
				$label = Image::getHtml(System::getContainer()->get('contao.image.factory')->create($projectDir . '/' . $objFile->path, array(75, 50, 'center_top'))->getUrl($projectDir), '', 'class="theme_preview"') . ' ' . $label;
			}
		}

		return RecordLabel::fromHtml($label);
	}

	/**
	 * Return all template folders as array
	 *
	 * @return array
	 */
	public function getTemplateFolders()
	{
		return $this->doGetTemplateFolders('templates');
	}

	/**
	 * Return all template folders as array
	 *
	 * @param string  $path
	 * @param integer $level
	 *
	 * @return array
	 */
	protected function doGetTemplateFolders($path, $level = 0)
	{
		$return = array();
		$projectDir = System::getContainer()->getParameter('kernel.project_dir');

		foreach (Folder::scan($projectDir . '/' . $path) as $file)
		{
			if (is_dir($projectDir . '/' . $path . '/' . $file))
			{
				$return[$path . '/' . $file] = str_repeat(" \u{a0} \u{a0} ", $level) . $file;
				$return = array_merge($return, $this->doGetTemplateFolders($path . '/' . $file, $level + 1));
			}
		}

		return $return;
	}

	/**
	 * Check permissions on the "import theme" link.
	 */
	public function importTheme(DataContainerOperation $operation)
	{
		if (!System::getContainer()->get('security.helper')->isGranted(ContaoCorePermissions::USER_CAN_IMPORT_THEMES))
		{
			$operation->hide();
		}
	}

	/**
	 * Check permissions on the "export theme" button.
	 */
	public function exportTheme(DataContainerOperation $operation)
	{
		if (!System::getContainer()->get('security.helper')->isGranted(ContaoCorePermissions::USER_CAN_EXPORT_THEMES))
		{
			$operation->hide();
		}
	}
}
