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
use Contao\System;

/**
 * Provide miscellaneous methods that are used by the data configuration array.
 *
 * @internal
 */
class tl_log extends Backend
{
	/**
	 * Colorize the log entries depending on their category
	 *
	 * @param array  $row
	 * @param string $label
	 *
	 * @return RecordLabel
	 */
	public function colorize($row, $label)
	{
		$class = 'ellipsis';

		switch ($row['action'])
		{
			case 'CONFIGURATION':
			case 'REPOSITORY':
				$class .= ' tl_blue';
				break;

			case 'CRON':
				$class .= ' tl_green';
				break;

			case 'ERROR':
				$class .= ' tl_red';
				break;

			default:
				if (isset($GLOBALS['TL_HOOKS']['colorizeLogEntries']) && is_array($GLOBALS['TL_HOOKS']['colorizeLogEntries']))
				{
					foreach ($GLOBALS['TL_HOOKS']['colorizeLogEntries'] as $callback)
					{
						$label = System::importStatic($callback[0])->{$callback[1]}($row, $label, $class);
					}
				}
				break;
		}

		return RecordLabel::fromHtml('<div class="' . $class . '">' . $label . '</div>');
	}
}
