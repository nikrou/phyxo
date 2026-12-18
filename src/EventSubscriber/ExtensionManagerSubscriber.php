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

namespace App\EventSubscriber;

use App\Services\ActivePlugins;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * The console commands of a plugin (Plugins\<id>\Command\...) are services like the others: they are hidden from
 * the list and cannot be run while the plugin is not active.
 */
class ExtensionManagerSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly ActivePlugins $activePlugins)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ConsoleEvents::COMMAND => ['checkAvailability'],
        ];
    }

    public function checkAvailability(ConsoleCommandEvent $event): void
    {
        $command = $event->getCommand();
        if ($command === null) {
            return;
        }

        if ($command->getName() === 'list' && $command->getApplication() !== null) {
            foreach ($command->getApplication()->all() as $applicationCommand) {
                if (!$this->isAvailable($applicationCommand)) {
                    $applicationCommand->setHidden(true);
                }
            }
        } elseif (!$this->isAvailable($command)) {
            $event->disableCommand();
        }
    }

    private function isAvailable(Command $command): bool
    {
        $pluginId = self::getPluginId($command);

        return $pluginId === null || $this->activePlugins->isActive($pluginId);
    }

    public static function getPluginId(Command $command): ?string
    {
        return preg_match('`^Plugins\\\\([^\\\\]+)\\\\Command\\\\`', $command::class, $matches) ? $matches[1] : null;
    }
}
