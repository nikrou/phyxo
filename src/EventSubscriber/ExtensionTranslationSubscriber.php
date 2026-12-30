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
use App\Services\CurrentTheme;
use App\Utils\RuntimeTranslator;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

class ExtensionTranslationSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly RuntimeTranslator $runtimeTranslator,
        private readonly ActivePlugins $activePlugins,
        private readonly string $pluginsDir,
        private readonly string $themesDir,
        private readonly string $defaultLanguage,
        private readonly CurrentTheme $currentTheme,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['loadExtensionTranslation', 17],
        ];
    }

    public function loadExtensionTranslation(RequestEvent $event): void
    {
        if ($event->isMainRequest() === false) {
            return;
        }

        $request = $event->getRequest();
        // a visitor who never logged in has neither in session: same defaults as LocaleSubscriber and ThemePathSubscriber
        $locale = $request->getSession()->get('_locale', $this->defaultLanguage);
        $theme = $this->currentTheme->getId($request);

        // the last catalogue added wins: the theme can replace the texts of the plugins
        foreach ($this->activePlugins->getIds() as $pluginId) {
            $this->addCatalogues(sprintf('%s/%s/translations', $this->pluginsDir, $pluginId), $locale);
        }

        $this->addCatalogues(sprintf('%s/%s/translations', $this->themesDir, $theme), $locale);
    }

    private function addCatalogues(string $translationsDir, string $locale): void
    {
        foreach (['messages', 'admin'] as $domain) {
            $file = sprintf('%s/%s+intl-icu.%s.php', $translationsDir, $domain, $locale);
            if (is_readable($file)) {
                $this->runtimeTranslator->addRuntimeResource('php', $file, $locale, $domain);
            }
        }
    }
}
