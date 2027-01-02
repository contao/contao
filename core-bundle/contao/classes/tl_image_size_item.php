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

/**
 * Provide miscellaneous methods that are used by the data configuration array.
 *
 * @internal
 */
class tl_image_size_item extends Backend
{
	/**
	 * List an image size item
	 *
	 * @param array $row
	 *
	 * @return RecordLabel
	 */
	public function listImageSizeItem($row, $label)
	{
		if ($row['width'] || $row['height'])
		{
			$label .= ' <span style="padding-left:3px">' . $row['width'] . 'x' . $row['height'] . '</span>';
		}

		if ($row['zoom'])
		{
			$label .= ' <span class="label-info">(' . $row['zoom'] . '%)</span>';
		}

		return RecordLabel::fromHtml($label);
	}
}
