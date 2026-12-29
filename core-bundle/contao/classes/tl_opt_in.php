<?php

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

use Contao\Backend;
use Contao\Controller;
use Contao\CoreBundle\DataContainer\DataContainerOperation;
use Contao\CoreBundle\Exception\InvalidRequestTokenException;
use Contao\Database;
use Contao\DataContainer;
use Contao\Input;
use Contao\Message;
use Contao\OptInModel;
use Contao\System;
use Symfony\Component\Security\Csrf\CsrfToken;

/**
 * Provide miscellaneous methods that are used by the data configuration array.
 *
 * @internal
 */
class tl_opt_in extends Backend
{
	/**
	 * Show the related records
	 *
	 * @param array $data
	 * @param array $row
	 */
	public function showRelatedRecords($data, $row)
	{
		System::loadLanguageFile('tl_opt_in_related');
		Controller::loadDataContainer('tl_opt_in_related');

		$objRelated = Database::getInstance()
			->prepare("SELECT * FROM tl_opt_in_related WHERE pid=?")
			->execute($row['id']);

		while ($objRelated->next())
		{
			$arrAdd = array();
			$arrRow = $objRelated->row();

			foreach ($arrRow as $k => $v)
			{
				$label = is_array($GLOBALS['TL_DCA']['tl_opt_in_related']['fields'][$k]['label'] ?? null) ? $GLOBALS['TL_DCA']['tl_opt_in_related']['fields'][$k]['label'][0] : ($GLOBALS['TL_DCA']['tl_opt_in_related']['fields'][$k]['label'] ?? null);

				$arrAdd[$label] = $v;
			}

			$data['tl_opt_in_related'][] = $arrAdd;
		}

		return $data;
	}

	/**
	 * Resend the double opt-in token
	 *
	 * @param DataContainer $dc
	 */
	public function resendToken(DataContainer $dc)
	{
		$request = System::getContainer()->get('request_stack')->getCurrentRequest();

		if ((!$request || $request->isMethodSafe()) && !System::getContainer()->get('contao.csrf.token_manager')->isTokenValid(new CsrfToken(System::getContainer()->getParameter('contao.csrf_token_name'), Input::get('rt'))))
		{
			throw new InvalidRequestTokenException('Invalid CSRF token. Please reload the page and try again.');
		}

		$model = OptInModel::findById($dc->id);

		System::getContainer()->get('contao.opt_in')->find($model->token)->send();
		Message::addConfirmation(sprintf($GLOBALS['TL_LANG']['MSC']['resendToken'], $model->email));
		Controller::redirect($this->getReferer());
	}

	/**
	 * Adjust the resend token button
	 */
	public function resendButton(DataContainerOperation $operation): void
	{
		$row = $operation->getRecord();

		if ($row['confirmedOn'] || $row['invalidatedThrough'] || !$row['emailSubject'] || !$row['emailText'] || $row['removeOn'] <= time())
		{
			$operation->hide();
		}
	}
}
