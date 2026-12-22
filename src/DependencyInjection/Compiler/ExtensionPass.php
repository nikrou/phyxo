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

namespace App\DependencyInjection\Compiler;

use App\EventListener\PluginEventListener;
use App\Services\ActivePlugins;
use App\Twig\ThemeLoader;
use Override;
use Phyxo\Extension\AbstractPlugin;
use Phyxo\Extension\AbstractTheme;
use Phyxo\Plugin\Plugins;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\Config\Resource\GlobResource;
use Symfony\Component\DependencyInjection\Argument\ServiceClosureArgument;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Yaml\Yaml;

/**
 * Indexes the theme and plugin services by their id, taken from their namespace, so that an extension does not have
 * to repeat it in an #[AsTaggedItem] attribute (index methods of tagged locators are deprecated since Symfony 8.1).
 *
 * The events a plugin subscribes to are registered in the container, as adding listeners at runtime is deprecated
 * since Symfony 8.2, through listeners that call the plugin only while it is active.
 *
 * The templates/ directory of each plugin is the Twig namespace @<plugin id>, so that a template of a plugin cannot
 * replace a template of the theme.
 *
 * The versions of the plugins are kept in a parameter, for PluginUpdateSubscriber.
 */
class ExtensionPass implements CompilerPassInterface
{
    public const string THEME_TAG = 'phyxo.theme';
    public const string PLUGIN_TAG = 'phyxo.plugin';
    public const string ID_ATTRIBUTE = 'id';
    public const string PLUGIN_VERSIONS_PARAMETER = 'phyxo.plugin_versions';

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        foreach ($this->findExtensions($container, self::THEME_TAG, AbstractTheme::class) as $serviceId => $class) {
            $this->setId($container->getDefinition($serviceId), self::THEME_TAG, $class::getThemeId());
        }

        foreach ($this->findExtensions($container, self::PLUGIN_TAG, AbstractPlugin::class) as $serviceId => $class) {
            $pluginId = $class::getPluginId();
            $definition = $container->getDefinition($serviceId);
            $this->setId($definition, self::PLUGIN_TAG, $pluginId);

            $definition->clearTag('kernel.event_subscriber');
            foreach (self::getListeners($class::getSubscribedEvents()) as [$eventName, $method, $priority]) {
                $container->register(sprintf('phyxo.plugin_listener.%s.%s.%s', $pluginId, $eventName, $method), PluginEventListener::class)
                    ->setArguments([$pluginId, new ServiceClosureArgument(new Reference($serviceId)), $method, new Reference(ActivePlugins::class)])
                    ->addTag('kernel.event_listener', ['event' => $eventName, 'method' => '__invoke', 'priority' => $priority]);
            }
        }

        $this->addPluginTemplatePaths($container);
        $this->setPluginVersions($container);
    }

    private function setPluginVersions(ContainerBuilder $container): void
    {
        $pluginsDir = $container->hasParameter('plugins_dir') ? $container->getParameterBag()->resolveValue($container->getParameter('plugins_dir')) : null;
        $versions = [];
        foreach (is_string($pluginsDir) ? glob($pluginsDir . '/*/' . Plugins::CONFIG_FILE) ?: [] : [] as $configFile) {
            $container->addResource(new FileResource($configFile));
            $config = Yaml::parseFile($configFile);
            if (is_array($config) && is_scalar($config['version'] ?? null)) {
                $versions[basename(dirname($configFile))] = (string) $config['version'];
            }
        }

        $container->setParameter(self::PLUGIN_VERSIONS_PARAMETER, $versions);
    }

    private function addPluginTemplatePaths(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(ThemeLoader::class) || !$container->hasParameter('plugins_dir')) {
            return;
        }

        $pluginsDir = $container->getParameterBag()->resolveValue($container->getParameter('plugins_dir'));
        if (!is_string($pluginsDir) || !is_dir($pluginsDir)) {
            return;
        }

        $themeLoader = $container->getDefinition(ThemeLoader::class);
        foreach (self::findPluginTemplateDirs($pluginsDir) as $pluginId => $templatesDir) {
            $themeLoader->addMethodCall('addPath', [$templatesDir, $pluginId]);
        }

        // a plugin copied by hand rebuilds the container in debug mode
        $container->addResource(new GlobResource($pluginsDir, '/*/templates', false));
    }

    /**
     * @return array<string, string>
     */
    public static function findPluginTemplateDirs(string $pluginsDir): array
    {
        $dirs = [];
        foreach (glob($pluginsDir . '/*/templates', GLOB_ONLYDIR) ?: [] as $templatesDir) {
            $dirs[basename(dirname($templatesDir))] = $templatesDir;
        }

        return $dirs;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $baseClass
     *
     * @return array<string, class-string<T>>
     */
    private function findExtensions(ContainerBuilder $container, string $tag, string $baseClass): array
    {
        $extensions = [];
        foreach (array_keys($container->findTaggedServiceIds($tag)) as $serviceId) {
            $class = $container->getParameterBag()->resolveValue($container->getDefinition($serviceId)->getClass() ?? $serviceId);
            if (is_string($class) && is_subclass_of($class, $baseClass)) {
                $extensions[$serviceId] = $class;
            }
        }

        return $extensions;
    }

    private function setId(Definition $definition, string $tag, string $id): void
    {
        $definition->clearTag($tag);
        $definition->addTag($tag, [self::ID_ATTRIBUTE => $id]);
    }

    /**
     * Reads the forms getSubscribedEvents() can return: "method", ["method", priority], a list of them, or the named
     * keys of Symfony 8.2 (["method" => "onEvent", "priority" => 10]).
     *
     * @param array<string, mixed> $subscribedEvents
     *
     * @return list<array{string, string, int}>
     */
    public static function getListeners(array $subscribedEvents): array
    {
        $listeners = [];
        foreach ($subscribedEvents as $eventName => $params) {
            $definitions = is_string($params) || isset($params['method']) || (is_array($params) && is_string($params[0] ?? null)) ? [$params] : $params;
            foreach ((array) $definitions as $listener) {
                if (is_string($listener)) {
                    $listeners[] = [$eventName, $listener, 0];
                } elseif (is_array($listener)) {
                    $listeners[] = [$eventName, (string) ($listener['method'] ?? $listener[0]), (int) ($listener['priority'] ?? $listener[1] ?? 0)];
                }
            }
        }

        return $listeners;
    }
}
