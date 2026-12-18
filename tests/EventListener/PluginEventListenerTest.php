<?php
/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\EventListener;

use App\EventListener\PluginEventListener;
use App\Services\ActivePlugins;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use stdClass;
use Symfony\Component\EventDispatcher\EventDispatcher;

class PluginEventListenerTest extends TestCase
{
    use ProphecyTrait;

    public function testThePluginIsCalledOnlyWhileActive(): void
    {
        $plugin = new class {
            /** @var list<object> */
            public array $events = [];

            public function onEvent(object $event): void
            {
                $this->events[] = $event;
            }
        };
        $activePlugins = $this->prophesize(ActivePlugins::class);
        $listener = new PluginEventListener('Example', static fn (): object => $plugin, 'onEvent', $activePlugins->reveal());
        $event = new stdClass();

        $activePlugins->isActive('Example')->willReturn(false);
        $listener($event, 'event', new EventDispatcher());
        $this->assertSame([], $plugin->events);

        $activePlugins->isActive('Example')->willReturn(true);
        $listener($event, 'event', new EventDispatcher());
        $this->assertSame([$event], $plugin->events);
    }
}
