<?php

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

use Contao\Backend;
use Contao\CoreBundle\DataContainer\RecordLabel;
use Contao\DataContainer;
use Contao\Image\ResizeOptions;
use Contao\StringUtil;
use Contao\System;

/**
 * Provide miscellaneous methods that are used by the data configuration array.
 *
 * @internal
 */
class tl_image_size extends Backend
{
	/**
	 * List an image size
	 *
	 * @param array $row
	 *
	 * @return RecordLabel
	 */
	public function listImageSize($row, $label)
	{
		if ($row['width'] || $row['height'])
		{
			$label .= ' <span class="label-info">' . $row['width'] . 'x' . $row['height'] . '</span>';
		}

		if ($row['zoom'])
		{
			$label .= ' <span class="label-info">(' . (int) $row['zoom'] . '%)</span>';
		}

		return RecordLabel::fromHtml($label);
	}

	/**
	 * Return the image format options
	 *
	 * @param DataContainer $dc
	 *
	 * @return array
	 */
	public function getFormats(DataContainer|null $dc = null)
	{
		$formats = array();
		$missingSupport = array();

		if ($dc->value)
		{
			$formats = StringUtil::deserialize($dc->value, true);
		}

		$imageExtensions = System::getContainer()->getParameter('contao.image.valid_extensions');

		$supporedFormats = $this->getSupportedFormats();
		$supporedFormats['jpg'] = true;
		$supporedFormats['png'] = true;
		$supporedFormats['gif'] = true;

		foreach ($supporedFormats as $format => $isSupported)
		{
			if (!in_array($format, $imageExtensions))
			{
				continue;
			}

			if (!$isSupported)
			{
				$missingSupport[] = $format;

				continue;
			}

			foreach ($supporedFormats as $subFormat => $subFormatSupported)
			{
				if (
					!$subFormatSupported
					|| $subFormat === $format
					|| 'gif' === $subFormat
					|| (in_array($format, array('jpg', 'png', 'gif')) && in_array($subFormat, array('jpg', 'png', 'gif')))
				) {
					continue;
				}

				if ('jpg' === $format)
				{
					$formats[] = "jpg:jpg,$subFormat;jpeg:jpeg,$subFormat";
				}
				else
				{
					$formats[] = "$format:$format,$subFormat";
				}
			}
		}

		if ($missingSupport)
		{
			$GLOBALS['TL_DCA']['tl_image_size']['fields']['formats']['label'] = array
			(
				$GLOBALS['TL_LANG']['tl_image_size']['formats'][0],
				sprintf($GLOBALS['TL_LANG']['tl_image_size']['formatsNotSupported'], implode(', ', $missingSupport)),
			);
		}

		$options = array();
		$formats = array_values(array_unique($formats));

		foreach ($formats as $format)
		{
			list($first) = explode(';', $format);
			list($from, $to) = explode(':', $first);
			$chunks = array_values(array_diff(explode(',', $to), array($from)));

			$options[$format] = strtoupper($from) . ' → ' . strtoupper($chunks[0]);
		}

		asort($options);

		return $options;
	}

	/**
	 * Return the image metadata fields
	 *
	 * @param DataContainer $dc
	 *
	 * @return array
	 */
	public function getMetadataFields(DataContainer|null $dc = null)
	{
		$options = array();

		foreach ((new ResizeOptions())->getPreserveCopyrightMetadata() as $key => $value)
		{
			$options[serialize(array($key => $value))] = strtoupper($key) . ' (' . implode(', ', iterator_to_array(new RecursiveIteratorIterator(new RecursiveArrayIterator($value)))) . ')';
		}

		return $options;
	}

	/**
	 * Check if WEBP, AVIF, HEIC, or JXL is supported
	 *
	 * @return array
	 */
	private function getSupportedFormats()
	{
		$supported = array
		(
			'webp' => false,
			'avif' => false,
			'heic' => false,
			'jxl' => false,
		);

		$imagine = System::getContainer()->get('contao.image.imagine');

		foreach (array_keys($supported) as $format)
		{
			$supported[$format] = $imagine->getDriverInfo()->isFormatSupported($format);
		}

		return $supported;
	}
}
