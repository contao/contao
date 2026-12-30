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
 * Marks an uploadable widget that stores its files separately from validate().
 *
 * The form calls storeFiles() only after all fields have been validated, so
 * that a rejected submission cannot overwrite existing files.
 */
interface StoreFilesWidgetInterface
{
	/**
	 * Move the validated files to the upload folder
	 */
	public function storeFiles();
}
