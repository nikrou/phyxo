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

use App\DataMapper\UserMapper;
use App\Enum\ConfEnum;
use App\Enum\ExtensionCategory;
use Phyxo\Conf;
use Phyxo\Language\Languages;
use Phyxo\Plugin\Plugins;
use Phyxo\Theme\Themes;

/**
 * @phpstan-type LocalExtension array{extension: int, name: string, version: string}
 */
class ExtensionCatalog
{
    private const string IGNORED_PARAM = 'updates_ignored';

    public function __construct(
        private readonly ExtensionServer $server,
        private readonly Plugins $plugins,
        private readonly Themes $themes,
        private readonly Languages $languages,
        private readonly Conf $conf,
        private readonly UserMapper $userMapper,
    ) {
    }

    /**
     * @return list<ExtensionUpdate>
     */
    public function getUpdates(ExtensionCategory $category): array
    {
        $localExtensions = $this->getInstalledExtensionsPublishedOnSite($category);
        if ($localExtensions === []) {
            return [];
        }

        $revisions = $this->server->getLastRevisions(
            $category,
            $this->getLang(),
            array_values(array_unique(array_column($localExtensions, 'extension')))
        );
        $ignored = $this->getIgnored($category);

        $updates = [];
        foreach ($localExtensions as $id => $localExtension) {
            $revision = $revisions[$localExtension['extension']] ?? null;
            if ($revision === null || !version_compare($localExtension['version'], $revision->revisionName, '<')) {
                continue;
            }

            $updates[] = new ExtensionUpdate($category, (string) $id, $localExtension['name'], $localExtension['version'], $revision, in_array((string) $id, $ignored, true));
        }

        return $updates;
    }

    public function findUpdate(ExtensionCategory $category, string $id): ?ExtensionUpdate
    {
        foreach ($this->getUpdates($category) as $update) {
            if ($update->id === $id) {
                return $update;
            }
        }

        return null;
    }

    /**
     * @return list<ServerRevision>
     */
    public function getNewExtensions(ExtensionCategory $category): array
    {
        $revisions = array_values($this->server->getLastRevisions(
            $category,
            $this->getLang(),
            [],
            array_values(array_unique(array_column($this->getInstalledExtensionsPublishedOnSite($category), 'extension')))
        ));

        if ($category === ExtensionCategory::LANGUAGES) {
            // a language package is named "<Language> [<COUNTRY>]"
            $revisions = array_values(array_filter($revisions, fn (ServerRevision $revision): bool => preg_match('/^.*? \[[A-Z]{2}\]$/', $revision->extensionName) === 1));
            usort($revisions, fn (ServerRevision $a, ServerRevision $b): int => strcasecmp($a->extensionName, $b->extensionName));
        }

        return $revisions;
    }

    public function findNewExtension(ExtensionCategory $category, int $revisionId): ?ServerRevision
    {
        foreach ($this->getNewExtensions($category) as $revision) {
            if ($revision->revisionId === $revisionId) {
                return $revision;
            }
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    public function getPluginsNotPublishedForThisVersion(): array
    {
        $localPlugins = array_filter($this->getInstalledExtensionsPublishedOnSite(ExtensionCategory::PLUGINS), fn (array $plugin): bool => $plugin['version'] !== 'auto');
        if ($localPlugins === []) {
            return [];
        }

        $compatibleVersions = [];
        foreach ($this->server->getAllRevisions(ExtensionCategory::PLUGINS, array_values(array_unique(array_column($localPlugins, 'extension')))) as $revision) {
            $compatibleVersions[$revision->extensionId][] = $revision->revisionName;
        }

        $incompatiblePlugins = [];
        foreach ($localPlugins as $id => $plugin) {
            if (!in_array($plugin['version'], $compatibleVersions[$plugin['extension']] ?? [], true)) {
                $incompatiblePlugins[(string) $id] = $plugin['version'];
            }
        }

        return $incompatiblePlugins;
    }

    /**
     * @return list<string>
     */
    public function getIgnored(ExtensionCategory $category): array
    {
        $ignored = $this->conf[self::IGNORED_PARAM];
        if (!is_array($ignored) || !isset($ignored[$category->value]) || !is_array($ignored[$category->value])) {
            return [];
        }

        return array_values(array_map(strval(...), array_filter($ignored[$category->value], is_scalar(...))));
    }

    public function ignore(ExtensionCategory $category, string $id): void
    {
        $ignored = $this->getIgnored($category);
        if (!in_array($id, $ignored, true)) {
            $ignored[] = $id;
            $this->setIgnored($category, $ignored);
        }
    }

    public function resetIgnored(ExtensionCategory $category): void
    {
        $this->setIgnored($category, []);
    }

    /**
     * @param list<string> $ids
     */
    public function setIgnored(ExtensionCategory $category, array $ids): void
    {
        $ignored = $this->conf[self::IGNORED_PARAM];
        if (!is_array($ignored)) {
            $ignored = [];
        }

        foreach (ExtensionCategory::cases() as $case) {
            $ignored[$case->value] ??= [];
        }

        $ignored[$category->value] = array_values(array_unique($ids));
        $this->conf->addOrUpdateParam(self::IGNORED_PARAM, $ignored, ConfEnum::JSON);
    }

    /**
     * @return array<string, LocalExtension>
     */
    public function getInstalledExtensionsPublishedOnSite(ExtensionCategory $category): array
    {
        $fsExtensions = match ($category) {
            ExtensionCategory::PLUGINS => $this->plugins->getFsPlugins(),
            ExtensionCategory::THEMES => $this->themes->getFsThemes(),
            ExtensionCategory::LANGUAGES => $this->languages->getFsLanguages(),
        };

        $localExtensions = [];
        foreach ($fsExtensions as $id => $fsExtension) {
            if (!is_array($fsExtension) || !isset($fsExtension['extension']) || !is_numeric($fsExtension['extension'])) {
                continue;
            }

            $localExtensions[(string) $id] = [
                'extension' => (int) $fsExtension['extension'],
                'name' => isset($fsExtension['name']) && is_scalar($fsExtension['name']) ? (string) $fsExtension['name'] : (string) $id,
                'version' => isset($fsExtension['version']) && is_scalar($fsExtension['version']) ? (string) $fsExtension['version'] : '0',
            ];
        }

        return $localExtensions;
    }

    private function getLang(): string
    {
        return $this->userMapper->getUser()->getLang() ?: 'en';
    }
}
