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

use App\Services\ThemeSettingsManager;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Twig\Environment;

class ThemeConfigSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly ThemeSettingsManager $themeSettingsManager,
        private readonly Environment $twig,
        private readonly string $defaultTheme,
    ) {
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if ($event->isMainRequest() === false) {
            return;
        }

        $theme = $event->getRequest()->getSession()->get('_theme', $this->defaultTheme);
        $settings = is_string($theme) ? $this->themeSettingsManager->load($theme) : null;
        if ($settings !== null) {
            $this->twig->addGlobal('theme_config', $settings);
        }
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => 'onKernelRequest',
        ];
    }
}
