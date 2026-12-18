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

namespace App\EventListener;

use App\Services\ActivePlugins;
use Closure;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Calls a listener method of a plugin, only while the plugin is active (see ExtensionPass).
 */
final readonly class PluginEventListener
{
    /**
     * @param Closure(): object $plugin
     */
    public function __construct(
        private string $pluginId,
        private Closure $plugin,
        private string $method,
        private ActivePlugins $activePlugins,
    ) {
    }

    public function __invoke(object $event, string $eventName, EventDispatcherInterface $dispatcher): void
    {
        if (!$this->activePlugins->isActive($this->pluginId)) {
            return;
        }

        ($this->plugin)()->{$this->method}($event, $eventName, $dispatcher);
    }
}
