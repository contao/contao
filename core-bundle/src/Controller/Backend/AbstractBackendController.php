<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Controller\Backend;

use Contao\Ajax;
use Contao\BackendMain;
use Contao\BackendTemplate;
use Contao\CoreBundle\ContaoCoreBundle;
use Contao\CoreBundle\Controller\AbstractController;
use Contao\CoreBundle\Routing\ResponseContext\CoreResponseContextFactory;
use Contao\CoreBundle\Routing\ResponseContext\ResponseContextAccessor;
use Contao\CoreBundle\Twig\Interop\ContextFactory;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Attribute\AttributeBagInterface;

abstract class AbstractBackendController extends AbstractController
{
    public static function getSubscribedServices(): array
    {
        $services = parent::getSubscribedServices();

        $services['request_stack'] = RequestStack::class;
        $services['contao.twig.interop.context_factory'] = ContextFactory::class;
        $services['contao.routing.response_context_accessor'] = ResponseContextAccessor::class;
        $services['contao.routing.response_context_factory'] = CoreResponseContextFactory::class;

        return $services;
    }

    /**
     * Renders a Twig template with additional context for "@Contao/be_main".
     *
     * If the request was initiated by a Turbo frame or was set to accept a Turbo
     * stream, no additional context will be created by default. To overwrite the
     * behavior set $includeChromeContext to true/false.
     */
    protected function render(string $view, array $parameters = [], Response|null $response = null, bool|null $includeChromeContext = null): Response
    {
        $getBackendContext = function (Request $request) {
            // Ensure a response context is created
            if (!$this->container->get('contao.routing.response_context_accessor')->getResponseContext()) {
                $this->container->get('contao.routing.response_context_factory')->createWebpageResponseContext();
            }

            $templateClosure = new class extends BackendMain {
                public function __invoke(Request $request): BackendTemplate
                {
                    // Create an empty template, so that the template engine's parse() method won't
                    // do anything
                    $this->Template = new BackendTemplate();
                    $this->Template->version = $GLOBALS['TL_LANG']['MSC']['version'].' '.ContaoCoreBundle::getVersion();

                    // Handle Ajax request
                    if ($request->isXmlHttpRequest() && $action = $request->request->get('action')) {
                        $this->objAjax = new Ajax($action);
                        $this->objAjax->executePreActions();
                    }

                    $this->Template->setData($this->compileTemplateData($this->Template->getData()));

                    // Make sure the compile function is executed that adds additional context (see #4224)
                    $this->Template->getResponse();

                    return $this->Template; // @phpstan-ignore return.type
                }
            };

            return $this->container
                ->get('contao.twig.interop.context_factory')
                ->fromContaoTemplate($templateClosure($request))
            ;
        };

        $request = $this->getCurrentRequest();

        if (str_ends_with($view, '.stream.html.twig')) {
            if (!\in_array('text/vnd.turbo-stream.html', $request->getAcceptableContentTypes(), true)) {
                throw new \LogicException('The current route was not requested with "text/vnd.turbo-stream.html" in the "Accept" header but still tried to render a Turbo stream template. Protect the route with "condition: "\'text/vnd.turbo-stream.html\' in request.getAcceptableContentTypes()" or render a regular HTML response.');
            }

            $includeChromeContext ??= false;

            // Setting the request format will add the correct ContentType header and make
            // sure Symfony renders error pages correctly.
            $request->setRequestFormat('turbo_stream');
        }

        if ($includeChromeContext ?? true) {
            $parameters = [...$getBackendContext($request), ...$parameters];
        }

        $response = parent::render($view, $parameters, $response);

        // Set the status code to 422 if a widget did not validate, so that Turbo can
        // handle form errors.
        if (200 === $response->getStatusCode() && $this->container->get('request_stack')->getMainRequest()->attributes->has('_contao_widget_error')) {
            $response->setStatusCode(Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $response;
    }

    protected function getBackendSessionBag(): AttributeBagInterface|null
    {
        $sessionBag = $this->getCurrentRequest()->getSession()->getBag('contao_backend');

        return $sessionBag instanceof AttributeBagInterface ? $sessionBag : null;
    }

    private function getCurrentRequest(): Request
    {
        return $this->container->get('request_stack')->getCurrentRequest();
    }
}
