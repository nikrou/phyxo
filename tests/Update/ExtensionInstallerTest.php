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

namespace App\Tests\Update;

use App\Enum\ExtensionCategory;
use App\Repository\ThemeRepository;
use App\Services\ThemeAssetsPublisher;
use App\Update\ArchiveExtractor;
use App\Update\ExtensionInstaller;
use App\Update\ExtensionServer;
use App\Update\ExtensionUpdate;
use App\Update\ServerRevision;
use App\Update\UpdateException;
use App\Utils\DirectoryManager;
use Override;
use PHPUnit\Framework\TestCase;
use Phyxo\Language\LanguageActionException;
use Phyxo\Language\Languages;
use Phyxo\Plugin\Plugins;
use Phyxo\Theme\Themes;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Symfony\Component\Filesystem\Filesystem;

class ExtensionInstallerTest extends TestCase
{
    use ProphecyTrait;

    private string $workspace;

    /** @var ObjectProphecy<ExtensionServer> */
    private ObjectProphecy $server;

    /** @var ObjectProphecy<Plugins> */
    private ObjectProphecy $plugins;

    /** @var ObjectProphecy<Themes> */
    private ObjectProphecy $themes;

    /** @var ObjectProphecy<Languages> */
    private ObjectProphecy $languages;

    /** @var ObjectProphecy<ThemeRepository> */
    private ObjectProphecy $themeRepository;

    #[Override]
    protected function setUp(): void
    {
        $this->workspace = sys_get_temp_dir() . '/phyxo_installer_' . bin2hex(random_bytes(6));
        new Filesystem()->mkdir(array_map(fn (string $dir): string => $this->workspace . '/' . $dir, ['plugins', 'themes', 'translations', 'public_themes', 'archives']));

        $this->server = $this->prophesize(ExtensionServer::class);
        $this->plugins = $this->prophesize(Plugins::class);
        $this->themes = $this->prophesize(Themes::class);
        $this->languages = $this->prophesize(Languages::class);
        $this->themeRepository = $this->prophesize(ThemeRepository::class);
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->workspace);
    }

    public function testInstallPluginAddsItsDirectoryAndRemovesTheArchive(): void
    {
        $archive = $this->serveArchive(101, 'phyxo_install', ['NewPlugin/config.yaml' => "name: New plugin\nversion: 1.0.0\n"]);

        $this->assertSame('NewPlugin', $this->createInstaller()->install(ExtensionCategory::PLUGINS, 101));

        $this->assertFileExists($this->workspace . '/plugins/NewPlugin/config.yaml');
        $this->assertFileDoesNotExist($archive);
    }

    public function testInstallDoesNotReplaceAnInstalledExtension(): void
    {
        new Filesystem()->dumpFile($this->workspace . '/themes/mytheme/config.yaml', 'name: Mine');
        $archive = $this->serveArchive(101, 'phyxo_install', ['mytheme/config.yaml' => 'name: Other']);

        try {
            $this->createInstaller()->install(ExtensionCategory::THEMES, 101);
            $this->fail('The installation must be refused.');
        } catch (UpdateException $exception) {
            $this->assertSame('The extension mytheme is already installed.', $exception->getMessage());
        }

        $this->assertStringEqualsFile($this->workspace . '/themes/mytheme/config.yaml', 'name: Mine');
        $this->assertFileDoesNotExist($archive);
    }

    public function testUpdatePluginReplacesItsFilesAndLeavesItsUpdateToTheNextRequest(): void
    {
        new Filesystem()->dumpFile($this->workspace . '/plugins/MyPlugin/config.yaml', "version: 1.0.0\n");
        $this->serveArchive(201, 'phyxo_upgrade', ['MyPlugin/config.yaml' => "version: 1.1.0\n"]);

        $this->createInstaller()->update($this->createUpdate(ExtensionCategory::PLUGINS, 'MyPlugin', '1.0.0', 201, '1.1.0'));

        $this->assertStringEqualsFile($this->workspace . '/plugins/MyPlugin/config.yaml', "version: 1.1.0\n");
        $this->plugins->update(Argument::cetera())->shouldNotHaveBeenCalled();
    }

    public function testThePluginIsLoadedBeforeItsFilesAreReplaced(): void
    {
        $configFile = $this->workspace . '/plugins/MyPlugin/config.yaml';
        new Filesystem()->dumpFile($configFile, "version: 1.0.0\n");
        $this->serveArchive(201, 'phyxo_upgrade', ['MyPlugin/config.yaml' => "version: 1.1.0\n"]);
        $filesOfLoadedPlugin = null;
        $this->plugins->getPluginService('MyPlugin')->will(function () use ($configFile, &$filesOfLoadedPlugin): null {
            $filesOfLoadedPlugin ??= file_get_contents($configFile);

            return null;
        });

        $this->createInstaller()->update($this->createUpdate(ExtensionCategory::PLUGINS, 'MyPlugin', '1.0.0', 201, '1.1.0'));

        $this->assertSame("version: 1.0.0\n", $filesOfLoadedPlugin);
    }

    public function testUpdateThemeRecordsItsVersionAndRepublishesItsAssets(): void
    {
        $fs = new Filesystem();
        $fs->dumpFile($this->workspace . '/themes/mytheme/build/old.css', 'old');
        $fs->mirror($this->workspace . '/themes/mytheme/build', $this->workspace . '/public_themes/mytheme');
        $this->serveArchive(301, 'phyxo_upgrade', ['mytheme/config.yaml' => "version: 2.0.0\n", 'mytheme/build/new.css' => 'new']);
        $this->themes->getFsThemes()->willReturn(['mytheme' => ['name' => 'My theme', 'version' => '2.0.0']]);

        $this->createInstaller()->update($this->createUpdate(ExtensionCategory::THEMES, 'mytheme', '1.0.0', 301, '2.0.0'));

        $this->themes->getFsTheme('mytheme')->shouldHaveBeenCalled();
        $this->themeRepository->updateVersion('mytheme', '2.0.0')->shouldHaveBeenCalledOnce();
        $this->assertFileExists($this->workspace . '/public_themes/mytheme/new.css');
        $this->assertFileDoesNotExist($this->workspace . '/public_themes/mytheme/old.css');
    }

    public function testInstallLanguageActivatesIt(): void
    {
        $this->serveArchive(401, 'phyxo_install', ['messages+intl-icu.de_DE.php' => '<?php return [];']);
        $this->languages->getFsLanguages(true)->willReturn(['de_DE' => ['name' => 'Deutsch']]);

        $this->assertSame('de_DE', $this->createInstaller()->install(ExtensionCategory::LANGUAGES, 401));

        $this->assertFileExists($this->workspace . '/translations/messages+intl-icu.de_DE.php');
        $this->languages->performAction('activate', 'de_DE')->shouldHaveBeenCalledOnce();
    }

    public function testARefusedActivationOfTheInstalledLanguageIsReported(): void
    {
        $this->serveArchive(401, 'phyxo_install', ['messages+intl-icu.de_DE.php' => '<?php return [];']);
        $this->languages->getFsLanguages(true)->willReturn([]);
        $this->languages->performAction('activate', 'de_DE')->willThrow(new LanguageActionException('The language {language} does not exist.', ['language' => 'de_DE']));

        $this->expectException(UpdateException::class);
        $this->expectExceptionMessageIsOrContains('The language de_DE does not exist.');

        $this->createInstaller()->install(ExtensionCategory::LANGUAGES, 401);
    }

    public function testUpdateLanguageRecordsItsNewVersion(): void
    {
        $this->serveArchive(501, 'phyxo_upgrade', ['messages+intl-icu.de_DE.php' => '<?php return [];']);

        $this->createInstaller()->update($this->createUpdate(ExtensionCategory::LANGUAGES, 'de_DE', '5.0.0', 501, '6.0.0'));

        $this->assertFileExists($this->workspace . '/translations/messages+intl-icu.de_DE.php');
        $this->languages->recordVersionOfFiles('de_DE')->shouldHaveBeenCalledOnce();
    }

    private function createInstaller(): ExtensionInstaller
    {
        return new ExtensionInstaller(
            $this->server->reveal(),
            new ArchiveExtractor(false),
            $this->plugins->reveal(),
            $this->themes->reveal(),
            $this->languages->reveal(),
            $this->themeRepository->reveal(),
            new ThemeAssetsPublisher(new DirectoryManager(new Filesystem()), new Filesystem(), $this->workspace . '/themes', $this->workspace . '/public_themes'),
            $this->workspace . '/plugins',
            $this->workspace . '/themes',
            $this->workspace . '/translations',
            $this->workspace . '/public_themes',
        );
    }

    /**
     * @param array<string, string> $files
     */
    private function serveArchive(int $revisionId, string $origin, array $files): string
    {
        $archive = ZipBuilder::create($this->workspace . '/archives/' . $revisionId . '.zip', $files);
        $this->server->downloadRevision($revisionId, $origin)->willReturn($archive);

        return $archive;
    }

    private function createUpdate(ExtensionCategory $category, string $id, string $currentVersion, int $revisionId, string $revisionName): ExtensionUpdate
    {
        return new ExtensionUpdate($category, $id, $id, $currentVersion, new ServerRevision(1, $id, '', $revisionId, $revisionName, '', '', '', 0, '', ''), false);
    }
}
