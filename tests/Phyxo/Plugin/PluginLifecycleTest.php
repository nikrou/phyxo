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

namespace App\Tests\Phyxo\Plugin;

use App\Entity\Plugin;
use App\Enum\ExtensionStateType;
use App\Repository\PluginRepository;
use App\Services\AssetsManager;
use App\Twig\ThemeLoader;
use Override;
use PHPUnit\Framework\TestCase;
use Phyxo\Conf;
use Phyxo\Extension\AbstractPlugin;
use Phyxo\Plugin\Plugins;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use RuntimeException;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Plugins calls the install() and uninstall() methods of the plugin classes.
 */
class PluginLifecycleTest extends TestCase
{
    use ProphecyTrait;

    private const string PLUGINS_PATH = __DIR__ . '/../../fixtures/plugins';

    private string $workspace;

    /** @var ObjectProphecy<PluginRepository> */
    private ObjectProphecy $pluginRepository;

    /** @var ObjectProphecy<Conf> */
    private ObjectProphecy $conf;

    private RecordingPlugin $plugin;

    #[Override]
    protected function setUp(): void
    {
        $this->workspace = __DIR__ . '/../../tmp/plugins/' . bin2hex(random_bytes(8));
        new Filesystem()->mirror(self::PLUGINS_PATH, $this->workspace);

        $this->pluginRepository = $this->prophesize(PluginRepository::class);
        $this->conf = $this->prophesize(Conf::class);
        $this->plugin = new RecordingPlugin($this->createStub(AssetsManager::class), $this->createStub(ThemeLoader::class));
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove(dirname($this->workspace));
    }

    public function testActivatingANewPluginInstallsIt(): void
    {
        $plugins = $this->createPlugins([]);

        $this->assertNull($plugins->performAction('activate', 'Plugin1'));

        $this->assertSame(['install'], $this->plugin->calls);
        $this->pluginRepository->addPlugin(Argument::that(static fn (Plugin $plugin): bool => $plugin->getId() === 'Plugin1'))->shouldHaveBeenCalledOnce();
        $this->pluginRepository->updateState('Plugin1', ExtensionStateType::ACTIVE)->shouldHaveBeenCalledOnce();
    }

    public function testAFailedInstallationIsReportedAndNotRecorded(): void
    {
        $this->plugin->failure = 'The plugin needs the GD extension';
        $plugins = $this->createPlugins([]);

        $this->assertSame('The plugin needs the GD extension', $plugins->performAction('activate', 'Plugin1'));

        $this->pluginRepository->addPlugin(Argument::any())->shouldNotHaveBeenCalled();
        $this->pluginRepository->updateState(Argument::cetera())->shouldNotHaveBeenCalled();
    }

    public function testDeactivatingKeepsThePluginInstalled(): void
    {
        $plugins = $this->createPlugins([$this->dbPlugin('Plugin1', ExtensionStateType::ACTIVE)]);

        $this->assertNull($plugins->performAction('deactivate', 'Plugin1'));

        $this->assertSame([], $this->plugin->calls);
        $this->pluginRepository->updateState('Plugin1', ExtensionStateType::INACTIVE)->shouldHaveBeenCalledOnce();
        $this->pluginRepository->deleteById(Argument::any())->shouldNotHaveBeenCalled();
    }

    public function testUninstallingRemovesWhatThePluginCreatedAndItsSettings(): void
    {
        $plugins = $this->createPlugins([$this->dbPlugin('Plugin1', ExtensionStateType::ACTIVE)]);

        $this->assertNull($plugins->performAction('uninstall', 'Plugin1'));

        $this->assertSame(['uninstall'], $this->plugin->calls);
        $this->pluginRepository->updateState('Plugin1', ExtensionStateType::INACTIVE)->shouldHaveBeenCalledOnce();
        $this->pluginRepository->deleteById('Plugin1')->shouldHaveBeenCalledOnce();
        $this->conf->offsetUnset('plugin_Plugin1')->shouldHaveBeenCalledOnce();
        $this->assertDirectoryExists($this->workspace . '/Plugin1');
    }

    public function testDeletingAnInstalledPluginUninstallsItAndRemovesItsFiles(): void
    {
        $plugins = $this->createPlugins([$this->dbPlugin('Plugin1', ExtensionStateType::INACTIVE)]);

        $this->assertNull($plugins->performAction('delete', 'Plugin1'));

        $this->assertSame(['uninstall'], $this->plugin->calls);
        $this->pluginRepository->deleteById('Plugin1')->shouldHaveBeenCalledOnce();
        $this->assertDirectoryDoesNotExist($this->workspace . '/Plugin1');
    }

    public function testActivatingAPluginWhoseFilesAreNewerUpdatesIt(): void
    {
        $plugins = $this->createPlugins([$this->dbPlugin('Plugin1', ExtensionStateType::INACTIVE)->setVersion('0.0.9')]);

        $this->assertNull($plugins->performAction('activate', 'Plugin1'));

        $this->assertSame(['update from 0.0.9 to 0.1.0'], $this->plugin->calls);
        $this->pluginRepository->updateVersion('Plugin1', '0.1.0')->shouldHaveBeenCalledOnce();
        $this->pluginRepository->updateState('Plugin1', ExtensionStateType::ACTIVE)->shouldHaveBeenCalledOnce();
    }

    public function testActivatingAPluginWhoseFilesDidNotChangeDoesNotUpdateIt(): void
    {
        $plugins = $this->createPlugins([$this->dbPlugin('Plugin1', ExtensionStateType::INACTIVE)->setVersion('0.1.0')]);
        $this->pluginRepository->updateState('Plugin1', ExtensionStateType::ACTIVE)->shouldBeCalledOnce();

        $this->assertNull($plugins->performAction('activate', 'Plugin1'));

        $this->assertSame([], $this->plugin->calls);
    }

    public function testAPluginWithoutClassCanBeActivated(): void
    {
        $plugins = $this->createPlugins([]);

        $this->assertNull($plugins->performAction('activate', 'Plugin2'));

        $this->assertSame([], $this->plugin->calls);
        $this->pluginRepository->addPlugin(Argument::that(static fn (Plugin $plugin): bool => $plugin->getId() === 'Plugin2'))->shouldHaveBeenCalledOnce();
        $this->pluginRepository->updateState('Plugin2', ExtensionStateType::ACTIVE)->shouldHaveBeenCalledOnce();
    }

    public function testFilteringThePluginsByStateKeepsTheOtherPluginsInstalled(): void
    {
        $plugins = $this->createPlugins([
            $this->dbPlugin('Plugin1', ExtensionStateType::ACTIVE),
            $this->dbPlugin('Plugin2', ExtensionStateType::INACTIVE),
        ]);

        $this->assertSame(['Plugin1'], array_keys($plugins->getDbPlugins(ExtensionStateType::ACTIVE)));
        $this->assertSame(['Plugin1', 'Plugin2'], array_keys($plugins->getDbPlugins()));
    }

    public function testAnUnknownActionIsAnError(): void
    {
        $this->assertNotNull($this->createPlugins([])->performAction('explode', 'Plugin1'));
    }

    /**
     * @param list<Plugin> $dbPlugins
     */
    private function createPlugins(array $dbPlugins): Plugins
    {
        $this->pluginRepository->findAllByState(null)->willReturn($dbPlugins);

        // only Plugin1 has a class: Plugin2 stands for a plugin made of commands
        return new Plugins(
            $this->pluginRepository->reveal(),
            new ServiceLocator(['Plugin1' => fn (): AbstractPlugin => $this->plugin]),
            $this->conf->reveal(),
            $this->workspace,
        );
    }

    private function dbPlugin(string $id, ExtensionStateType $state): Plugin
    {
        return new Plugin()->setId($id)->setState($state)->setVersion('1.0.0');
    }
}

class RecordingPlugin extends AbstractPlugin
{
    /** @var list<string> */
    public array $calls = [];

    public ?string $failure = null;

    #[Override]
    public function install(): void
    {
        if ($this->failure !== null) {
            throw new RuntimeException($this->failure);
        }

        $this->calls[] = 'install';
    }

    #[Override]
    public function update(string $previousVersion, string $newVersion): void
    {
        $this->calls[] = sprintf('update from %s to %s', $previousVersion, $newVersion);
    }

    #[Override]
    public function uninstall(): void
    {
        $this->calls[] = 'uninstall';
    }
}
