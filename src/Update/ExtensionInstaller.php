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

namespace App\Update;

use App\Enum\ExtensionCategory;
use App\Repository\ThemeRepository;
use App\Utils\DirectoryManager;
use Phyxo\Language\LanguageActionException;
use Phyxo\Language\Languages;
use Phyxo\Plugin\Plugins;
use Phyxo\Theme\Themes;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The container is built from the files of the extensions: the cache must be cleared afterwards.
 */
class ExtensionInstaller
{
    private const string CONFIG_FILE = 'config.yaml';

    public function __construct(
        private readonly ExtensionServer $server,
        private readonly ArchiveExtractor $extractor,
        private readonly Plugins $plugins,
        private readonly Themes $themes,
        private readonly Languages $languages,
        private readonly ThemeRepository $themeRepository,
        private readonly DirectoryManager $directoryManager,
        private readonly string $pluginsDir,
        private readonly string $themesDir,
        private readonly string $translationsDir,
        private readonly string $publicThemesDir,
    ) {
    }

    /**
     * A language is activated; a plugin or a theme is only added to the list.
     */
    public function install(ExtensionCategory $category, int $revisionId): string
    {
        $archive = $this->server->downloadRevision($revisionId, 'phyxo_install');

        try {
            return match ($category) {
                ExtensionCategory::PLUGINS => $this->installPluginOrTheme($archive, $this->pluginsDir),
                ExtensionCategory::THEMES => $this->installPluginOrTheme($archive, $this->themesDir),
                ExtensionCategory::LANGUAGES => $this->installLanguage($archive),
            };
        } finally {
            new Filesystem()->remove($archive);
        }
    }

    public function update(ExtensionUpdate $update): void
    {
        $archive = $this->server->downloadRevision($update->revision->revisionId, 'phyxo_upgrade');

        try {
            match ($update->category) {
                ExtensionCategory::PLUGINS => $this->updatePlugin($archive, $update),
                ExtensionCategory::THEMES => $this->updateTheme($archive, $update),
                ExtensionCategory::LANGUAGES => $this->updateLanguage($archive, $update),
            };
        } finally {
            OpcacheResetter::reset();
            new Filesystem()->remove($archive);
        }
    }

    private function installPluginOrTheme(string $archive, string $targetDir): string
    {
        $id = $this->extractor->findExtensionId($archive, self::CONFIG_FILE);
        if (is_dir($targetDir . '/' . $id)) {
            throw new UpdateException(sprintf('The extension %s is already installed.', $id));
        }

        return $this->extractor->extractExtension($archive, self::CONFIG_FILE, $targetDir);
    }

    private function installLanguage(string $archive): string
    {
        $languageId = $this->extractor->extractLanguage($archive, $this->translationsDir);
        $this->languages->getFsLanguages(true);

        try {
            $this->languages->performAction('activate', $languageId);
        } catch (LanguageActionException $exception) {
            throw new UpdateException($exception->getMessage(), 0, $exception);
        }

        return $languageId;
    }

    private function updatePlugin(string $archive, ExtensionUpdate $update): void
    {
        // the container of this request creates the plugin with the arguments of its previous version; the next request
        // calls the update() method of the new one (PluginUpdateSubscriber)
        $this->plugins->getPluginService($update->id);
        $this->extractor->extractExtension($archive, self::CONFIG_FILE, $this->pluginsDir, $update->id);
    }

    private function updateTheme(string $archive, ExtensionUpdate $update): void
    {
        $this->extractor->extractExtension($archive, self::CONFIG_FILE, $this->themesDir, $update->id);
        $this->themes->getFsTheme($update->id);
        $version = $this->themes->getFsThemes()[$update->id]['version'] ?? $update->revision->revisionName;
        $this->themeRepository->updateVersion($update->id, is_scalar($version) ? (string) $version : $update->revision->revisionName);

        $this->republishAssetsOfActiveTheme($update->id);
    }

    private function republishAssetsOfActiveTheme(string $themeId): void
    {
        $buildDir = $this->themesDir . '/' . $themeId . '/build';
        $publishedDir = $this->publicThemesDir . '/' . $themeId;
        if (is_dir($buildDir) && file_exists($publishedDir)) {
            new Filesystem()->remove($publishedDir);
            $this->directoryManager->relativeSymlinkWithFallback($buildDir, $publishedDir);
        }
    }

    private function updateLanguage(string $archive, ExtensionUpdate $update): void
    {
        $this->extractor->extractLanguage($archive, $this->translationsDir, $update->id);
        $this->languages->recordVersionOfFiles($update->id);
    }
}
