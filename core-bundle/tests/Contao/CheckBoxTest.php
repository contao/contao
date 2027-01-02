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
use Contao\CoreBundle\Tests\TestCase;
use Contao\System;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Attribute\AttributeBag;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Twig\Environment;

class CheckBoxTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['TL_MIME']);

        $this->resetStaticProperties([System::class, Config::class]);

        parent::tearDown();
    }

    #[Group('legacy')]
    #[IgnoreDeprecations]
    public function testUsesTheOverriddenGenerateCheckboxMethod(): void
    {
        $twig = $this->createMock(Environment::class);
        $twig
            ->expects($this->once())
            ->method('render')
            ->with(
                '@Contao/backend/widget/checkbox.html.twig',
                $this->callback(static fn (array $context): bool => [['html' => 'custom foo'], ['html' => 'custom bar']] === $context['options']),
            )
            ->willReturn('widget')
        ;

        $sessionBag = new AttributeBag();
        $sessionBag->setName('contao_backend');

        $session = new Session(new MockArraySessionStorage());
        $session->registerBag($sessionBag);

        $request = new Request();
        $request->setSession($session);

        $container = $this->getContainerWithContaoConfiguration();
        $container->set('request_stack', new RequestStack([$request]));
        $container->set('twig', $twig);

        System::setContainer($container);

        $widget = new class(['multiple' => true, 'options' => [['value' => 'foo'], ['value' => 'bar']]]) extends CheckBox {
            protected function generateCheckbox($arrOption, $i): string
            {
                return 'custom '.$arrOption['value'];
            }
        };

        $this->expectUserDeprecationMessageMatches('/Overriding "Contao\\\\CheckBox::generateCheckbox\(\)" is deprecated/');

        $this->assertSame('widget', $widget->generate());
    }
}
