<?php

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao;

use Contao\CoreBundle\Controller\AltchaController;
use Contao\CoreBundle\String\HtmlAttributes;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class FormAltcha extends Widget
{
	public HtmlAttributes $altchaAttributes;

	/**
	 * @var boolean
	 */
	protected $blnForAttribute = true;

	/**
	 * @var string
	 */
	protected $strTemplate = 'form_altcha';

	/**
	 * @var string
	 */
	protected $strPrefix = 'widget widget-altcha';

	/**
	 * Use the raw request data.
	 *
	 * @param array $arrAttributes An optional attributes array
	 */
	public function __construct($arrAttributes=null)
	{
		parent::__construct($arrAttributes);
	}

	/**
	 * Parse the template file and return it as string.
	 *
	 * @param array $arrAttributes An optional attributes array
	 *
	 * @return string The template markup
	 */
	public function parse($arrAttributes = null): string
	{
		$request = $this->getContainer()->get('request_stack')->getCurrentRequest();

		if ($request && $this->getContainer()->get('contao.routing.scope_matcher')->isBackendRequest($request))
		{
			$objTemplate = new BackendTemplate('be_wildcard');
			$objTemplate->title = $this->label;

			return $objTemplate->parse();
		}

		$this->altchaAttributes = new HtmlAttributes();
		$this->altchaAttributes->set('name', $this->name);
		$this->altchaAttributes->set('challenge', $this->getContainer()->get('router')->generate(AltchaController::class));

		$config = array();

		if ($this->altchaAuto)
		{
			$config['auto'] = $this->altchaAuto;
		}

		if ($this->altchaHideLogo)
		{
			$config['hideLogo'] = true;
		}

		if ($this->altchaHideFooter)
		{
			$config['hideFooter'] = true;
		}

		if ($this->altchaFloating)
		{
			$config['display'] = 'floating';
		}

		if ($config)
		{
			$this->altchaAttributes->set('configuration', json_encode($config));
		}

		$this->canUseAltcha = $request->isSecure();

		if (!$this->canUseAltcha)
		{
			$host = $request->getHost();

			// The context is also considered secure if the host is 127.0.0.1, localhost or *.localhost.
			// https://developer.mozilla.org/en-US/docs/Web/Security/Secure_Contexts#when_is_a_context_considered_secure
			$this->canUseAltcha = \in_array($host, array('127.0.0.1', 'localhost')) || str_ends_with($host, '.localhost');
		}

		return parent::parse($arrAttributes);
	}

	/**
	 * @param mixed $varInput
	 */
	protected function validator($varInput): mixed
	{
		$altcha = $this->getContainer()->get('contao.altcha');

		try
		{
			$valid = \is_string($varInput) && '' !== $varInput && $altcha->validate($varInput);
		}
		catch (\InvalidArgumentException)
		{
			// A structurally invalid payload can only come from a tampered
			// request, so answer 400 instead of a form validation error.
			throw new BadRequestHttpException('Invalid ALTCHA payload given.');
		}

		if (!$valid)
		{
			$this->addError($GLOBALS['TL_LANG']['ERR']['altchaVerificationFailed']);
		}

		return $varInput;
	}
}
