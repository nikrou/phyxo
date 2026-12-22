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

namespace Phyxo\Extension;

use App\Services\AssetsManager;
use App\Twig\ThemeLoader;
use Override;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Class Plugins\<id>\<id> of a plugin, a service of the container. A plugin made only of console commands
 * (in Plugins\<id>\Command) does not need one.
 *
 * Its listeners (getSubscribedEvents()) are called only while the plugin is active.
 */
abstract class AbstractPlugin implements EventSubscriberInterface, ConfigurableExtensionInterface
{
    public function __construct(protected AssetsManager $assetsManager, private readonly ThemeLoader $themeLoader)
    {
    }

    public static function getPluginId(): string
    {
        $namespace = substr(static::class, 0, (int) strrpos(static::class, '\\'));

        return substr($namespace, (int) strrpos($namespace, '\\') + 1);
    }

    #[Override]
    public static function getSubscribedEvents(): array
    {
        return [];
    }

    /**
     * Called when the plugin is installed, before its first activation. An exception stops the installation, and its
     * message is displayed.
     */
    public function install(): void
    {
    }

    /**
     * Called on the first request after the files of the plugin were replaced by a new version, or when the plugin is
     * activated if it was inactive. An exception deactivates the plugin.
     */
    public function update(string $previousVersion, string $newVersion): void
    {
    }

    /**
     * Called when the plugin is uninstalled, to remove what install() created; its settings are removed by Phyxo.
     */
    public function uninstall(): void
    {
    }

    #[Override]
    public function getSettingsClass(): ?string
    {
        return null;
    }

    #[Override]
    public function getSettingsFormType(): ?string
    {
        return null;
    }

    #[Override]
    public function getAdminTemplate(): string
    {
        return 'extension_settings.html.twig';
    }

    public function addPluginCss(string $plugin_id, string $css): void
    {
        $this->addCss('plugin', $plugin_id, $css);
    }

    public function addThemeCss(string $theme_id, string $css): void
    {
        $this->addCss('theme', $theme_id, $css);
    }

    private function addCss(string $extension_type, string $extension_id, string $css): void
    {
        $this->assetsManager->addStylesheet($extension_type, $extension_id, $css);
    }

    public function addPluginScript(string $plugin_id, string $js): void
    {
        $this->addJs('plugin', $plugin_id, $js);
    }

    public function addThemeScript(string $theme_id, string $js): void
    {
        $this->addJs('theme', $theme_id, $js);
    }

    private function addJs(string $extension_type, string $extension_id, string $js): void
    {
        $this->assetsManager->addScript($extension_type, $extension_id, $js);
    }

    public function getThemeLoader(): ThemeLoader
    {
        return $this->themeLoader;
    }
}
