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
use Closure;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The console commands (Plugins\<id>\Command\...) and the controllers (Plugins\<id>\Controller\...) of a plugin are
 * services like the others, and the routes of the controllers are in the cached router: while the plugin is not
 * active, its commands are hidden from the list and cannot be run, and its routes answer 404.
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
            KernelEvents::CONTROLLER => ['checkControllerAvailability'],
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

    public function checkControllerAvailability(ControllerEvent $event): void
    {
        $controller = $event->getController();
        $class = match (true) {
            is_array($controller) => is_object($controller[0]) ? $controller[0]::class : (string) $controller[0],
            is_string($controller) => explode('::', $controller)[0],
            $controller instanceof Closure => null,
            is_object($controller) => $controller::class,
            default => null,
        };

        if ($class !== null && !$this->isClassAvailable($class)) {
            throw new NotFoundHttpException('The plugin of this page is not active.');
        }
    }

    private function isAvailable(Command $command): bool
    {
        return $this->isClassAvailable($command::class);
    }

    private function isClassAvailable(string $class): bool
    {
        $pluginId = self::getPluginIdOfClass($class);

        return $pluginId === null || $this->activePlugins->isActive($pluginId);
    }

    public static function getPluginId(Command $command): ?string
    {
        return self::getPluginIdOfClass($command::class);
    }

    public static function getPluginIdOfClass(string $class): ?string
    {
        return preg_match('`^Plugins\\\\([^\\\\]+)\\\\(Command|Controller)\\\\`', $class, $matches) ? $matches[1] : null;
    }
}
