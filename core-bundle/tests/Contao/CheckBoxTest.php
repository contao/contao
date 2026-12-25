<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Contao;

use Contao\CheckBox;
use Contao\Config;
use Contao\Controller;
use Contao\CoreBundle\Csrf\ContaoCsrfTokenManager;
use Contao\CoreBundle\Routing\ScopeMatcher;
use Contao\CoreBundle\Session\Attribute\ArrayAttributeBag;
use Contao\CoreBundle\Tests\TestCase;
use Contao\Image;
use Contao\Input;
use Contao\System;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

class CheckBoxTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $GLOBALS['TL_LANG']['MSC']['expandNode'] = 'Expand node';
        $GLOBALS['TL_LANG']['MSC']['collapseNode'] = 'Collapse node';
        $GLOBALS['TL_LANG']['MSC']['selectAll'] = 'Select all';
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TL_LANG'], $GLOBALS['TL_MIME']);

        $this->resetStaticProperties([Controller::class, Image::class, Input::class, System::class, Config::class]);

        parent::tearDown();
    }

    public function testAddsATitleToTheCheckboxGroupToggler(): void
    {
        $bag = new ArrayAttributeBag();
        $bag->setName('contao_backend');

        $session = new Session(new MockArraySessionStorage());
        $session->registerBag($bag);
        $session->start();

        $bag->set('checkbox_groups', ['cbc_test_open' => 1]);

        $request = Request::create('https://example.com/contao');
        $request->setSession($session);

        $requestStack = new RequestStack();
        $requestStack->push($request);

        $container = $this->getContainerWithContaoConfiguration($this->getTempDir());
        $container->setParameter('contao.web_dir', $this->getTempDir().'/public');
        $container->set('request_stack', $requestStack);
        $container->set('contao.routing.scope_matcher', $this->createMock(ScopeMatcher::class));
        $container->set('contao.csrf.token_manager', $this->createMock(ContaoCsrfTokenManager::class));

        System::setContainer($container);

        $widget = new CheckBox([
            'id' => 'test',
            'name' => 'test',
            'multiple' => true,
            'options' => [
                'open' => [['value' => 'a', 'label' => 'A']],
                'closed' => [['value' => 'b', 'label' => 'B']],
            ],
        ]);

        $html = $widget->generate();

        $this->assertMatchesRegularExpression('/<a href="[^"]*cbc=cbc_test_open[^"]*" title="Collapse node" class="foldable foldable--open"/', $html);
        $this->assertMatchesRegularExpression('/<a href="[^"]*cbc=cbc_test_closed[^"]*" title="Expand node" class="foldable"/', $html);
    }
}
