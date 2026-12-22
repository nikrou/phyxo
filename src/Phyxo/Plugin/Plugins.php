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

namespace Phyxo\Plugin;

use App\DependencyInjection\Compiler\ExtensionPass;
use App\Doctrine\Migrations\PluginMigrator;
use App\Entity\Plugin;
use App\Enum\ExtensionStateType;
use App\Enum\ExtensionType;
use App\Repository\PluginRepository;
use App\Services\ExtensionSettingsManager;
use Exception;
use Override;
use Phyxo\Conf;
use Phyxo\Extension\AbstractPlugin;
use Phyxo\Extension\Extensions;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Yaml\Yaml;

/**
 * @phpstan-type PluginParameters array{name: string, version: string, uri: string, description: string, author: string, extension?: string}
 */
class Plugins extends Extensions
{
    final public const string CONFIG_FILE = 'config.yaml';

    /** @var array<string, PluginParameters> */
    private array $fs_plugins = [];

    /** @var array<string, Plugin> */
    private array $db_plugins = [];
    private bool $fs_plugins_retrieved = false;
    private bool $db_plugins_retrieved = false;
    private ?string $plugins_root_path = null;

    /**
     * @param ContainerInterface $pluginServices classes of the plugins (AbstractPlugin), by plugin id
     */
    public function __construct(
        private readonly PluginRepository $pluginRepository,
        #[AutowireLocator(ExtensionPass::PLUGIN_TAG, indexAttribute: ExtensionPass::ID_ATTRIBUTE)]
        private readonly ContainerInterface $pluginServices = new ServiceLocator([]),
        private readonly ?Conf $conf = null,
        #[Autowire('%plugins_dir%')]
        ?string $pluginsDir = null,
        private readonly ?PluginMigrator $pluginMigrator = null,
    ) {
        $this->plugins_root_path = $pluginsDir;
    }

    /**
     * Null for a plugin made only of commands, or whose files were added after the container was built.
     */
    public function getPluginService(string $plugin_id): ?AbstractPlugin
    {
        $plugin = $this->pluginServices->has($plugin_id) ? $this->pluginServices->get($plugin_id) : null;

        return $plugin instanceof AbstractPlugin ? $plugin : null;
    }

    public function setRootPath(string $plugins_root_path): void
    {
        $this->plugins_root_path = $plugins_root_path;
    }

    private function getPluginDir(string $plugin_id): string
    {
        return $this->plugins_root_path . '/' . $plugin_id;
    }

    public function performAction(string $action, string $plugin_id): ?string
    {
        if (!$this->db_plugins_retrieved) {
            $this->getDbPlugins();
        }

        if (!$this->fs_plugins_retrieved) {
            $this->getFsPlugins();
        }

        $crt_db_plugin = $this->db_plugins[$plugin_id] ?? null;
        $error = null;

        try {
            switch ($action) {
                case 'install':
                    if ($crt_db_plugin !== null || !isset($this->fs_plugins[$plugin_id])) {
                        break;
                    }

                    $this->pluginMigrator?->migrate($plugin_id, $this->getPluginDir($plugin_id));
                    $this->getPluginService($plugin_id)?->install();
                    $plugin = new Plugin();
                    $plugin->setId($plugin_id);
                    $plugin->setVersion($this->fs_plugins[$plugin_id]['version']);
                    $this->pluginRepository->addPlugin($plugin);
                    $this->db_plugins[$plugin_id] = $plugin;
                    break;

                case 'activate':
                    if ($crt_db_plugin === null) {
                        $error = $this->performAction('install', $plugin_id);
                    } elseif ($crt_db_plugin->getState() === ExtensionStateType::ACTIVE) {
                        break;
                    } else {
                        $this->applyReplacedFiles($plugin_id, (string) $crt_db_plugin->getVersion());
                    }

                    if ($error === null && isset($this->db_plugins[$plugin_id])) {
                        $this->pluginRepository->updateState($plugin_id, ExtensionStateType::ACTIVE);
                        $this->db_plugins[$plugin_id]->setState(ExtensionStateType::ACTIVE);
                    }
                    break;

                case 'deactivate':
                    if ($crt_db_plugin === null || $crt_db_plugin->getState() !== ExtensionStateType::ACTIVE) {
                        break;
                    }

                    $this->pluginRepository->updateState($plugin_id, ExtensionStateType::INACTIVE);
                    $crt_db_plugin->setState(ExtensionStateType::INACTIVE);
                    break;

                case 'uninstall':
                    if ($crt_db_plugin === null) {
                        break;
                    }

                    $this->performAction('deactivate', $plugin_id);
                    $this->getPluginService($plugin_id)?->uninstall();
                    $this->pluginMigrator?->revert($plugin_id, $this->getPluginDir($plugin_id));
                    $this->pluginRepository->deleteById($plugin_id);
                    unset($this->db_plugins[$plugin_id]);
                    if ($this->conf !== null) {
                        ExtensionSettingsManager::deleteFromConf($this->conf, ExtensionType::PLUGIN, $plugin_id);
                    }
                    break;

                case 'restore':
                    $error = $this->performAction('uninstall', $plugin_id);
                    if ($error === null) {
                        $error = $this->performAction('activate', $plugin_id);
                    }
                    break;

                case 'delete':
                    if ($crt_db_plugin !== null) {
                        $error = $this->performAction('uninstall', $plugin_id);
                    }

                    if ($error === null && isset($this->fs_plugins[$plugin_id])) {
                        new Filesystem()->remove($this->plugins_root_path . '/' . $plugin_id);
                        unset($this->fs_plugins[$plugin_id]);
                    }
                    break;

                default:
                    $error = sprintf('Unknown action "%s"', $action);
            }
        } catch (Exception $exception) {
            $error = $exception->getMessage();
        }

        return $error;
    }

    /**
     * The files of an inactive plugin may have been replaced since it was deactivated.
     */
    private function applyReplacedFiles(string $plugin_id, string $recorded_version): void
    {
        if (isset($this->fs_plugins[$plugin_id]) && version_compare($recorded_version, (string) $this->fs_plugins[$plugin_id]['version'], '<')) {
            $this->update($plugin_id, $recorded_version);
        } else {
            $this->pluginMigrator?->migrate($plugin_id, $this->getPluginDir($plugin_id));
        }
    }

    public function update(string $plugin_id, string $previous_version): void
    {
        $this->getFsPlugin($plugin_id);
        $new_version = (string) $this->fs_plugins[$plugin_id]['version'];

        if (!isset($this->getDbPlugins()[$plugin_id])) {
            return;
        }

        $this->pluginMigrator?->migrate($plugin_id, $this->getPluginDir($plugin_id));
        $this->getPluginService($plugin_id)?->update($previous_version, $new_version);
        $this->pluginRepository->updateVersion($plugin_id, $new_version);
        $this->db_plugins[$plugin_id]->setVersion($new_version);
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function getFsExtensions(): array
    {
        return $this->getFsPlugins();
    }

    /**
     * Get plugins defined in the plugin directory.
     *
     * @return array<string, PluginParameters>
     */
    public function getFsPlugins(): array
    {
        if (!$this->fs_plugins_retrieved) {
            foreach (glob($this->plugins_root_path . '/*') ?: [] as $plugin_dir) {
                if (!is_readable($plugin_dir . '/' . self::CONFIG_FILE)) {
                    continue;
                }

                $this->getFsPlugin(basename($plugin_dir));
            }

            $this->fs_plugins_retrieved = true;
        }

        return $this->fs_plugins;
    }

    /**
     * Load metadata of a plugin in `fs_plugins` array.
     */
    public function getFsPlugin(string $plugin_id): void
    {
        $this->fs_plugins[$plugin_id] = $this->loadPluginParameters($plugin_id);
    }

    /**
     * @return PluginParameters
     */
    private function loadPluginParameters(string $plugin_id): array
    {
        $config_file = $this->plugins_root_path . '/' . $plugin_id . '/' . self::CONFIG_FILE;

        $plugin = [
            'name' => $plugin_id,
            'version' => '0',
            'uri' => '',
            'description' => '',
            'author' => '',
        ];
        $plugin_data = Yaml::parseFile($config_file);
        if (!empty($plugin_data['uri']) && ($pos = strpos((string) $plugin_data['uri'], 'extension_view.php?eid=')) !== false) {
            [, $extension] = explode('extension_view.php?eid=', (string) $plugin_data['uri']);
            if (is_numeric($extension)) {
                $plugin_data['extension'] = $extension;
            }
        }

        return array_merge($plugin, $plugin_data);
    }

    /**
     * @return array<string, Plugin>
     */
    public function getDbPlugins(?ExtensionStateType $state = null): array
    {
        if (!$this->db_plugins_retrieved) {
            $this->db_plugins = [];
            foreach ($this->pluginRepository->findAllByState() as $plugin) {
                $this->db_plugins[$plugin->getId()] = $plugin;
            }

            $this->db_plugins_retrieved = true;
        }

        if (!$state instanceof ExtensionStateType) {
            return $this->db_plugins;
        }

        return array_filter($this->db_plugins, static fn (Plugin $plugin): bool => $plugin->getState() === $state);
    }
}
