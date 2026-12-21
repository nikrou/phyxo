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

namespace Phyxo\Theme;

use App\DataMapper\UserMapper;
use App\Entity\Theme;
use App\Repository\ThemeRepository;
use Override;
use Phyxo\Extension\Extensions;
use Phyxo\Functions\Utils;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Yaml\Yaml;

/**
 * @phpstan-type ThemeParameters array{name: string, description: ?string, parent?: string, screenshot?: string, version: string, uri: ?string, author: string, admin_uri: ?bool}
 */
class Themes extends Extensions
{
    final public const string CONFIG_FILE = 'config.yaml';
    private ?string $themes_root_path = null;
    private array $fs_themes = [];
    private $db_themes = [];
    private bool $fs_themes_retrieved = false;
    private bool $db_themes_retrieved = false;

    public function __construct(private readonly ThemeRepository $themeRepository, private readonly UserMapper $userMapper, ?string $themesDir = null)
    {
        $this->themes_root_path = $themesDir;
    }

    public function setRootPath(string $themes_root_path): void
    {
        $this->themes_root_path = $themes_root_path;
    }

    /**
     * Perform requested actions.
     */
    public function performAction($action, string $theme_id): ?string
    {
        if (!$this->db_themes_retrieved) {
            $this->getDbThemes();
        }

        if (!$this->fs_themes_retrieved) {
            $this->getFsThemes();
        }

        if (isset($this->db_themes[$theme_id])) {
            $crt_db_theme = $this->db_themes[$theme_id];
        }

        $error = null;

        switch ($action) {
            case 'activate':
                if (isset($crt_db_theme)) {
                    // the theme is already active
                    break;
                }

                if (!isset($this->fs_themes[$theme_id])) {
                    $error = sprintf('The theme %s does not exist.', $theme_id);

                    break;
                }

                if (isset($this->fs_themes[$theme_id]['activable']) && !$this->fs_themes[$theme_id]['activable']) {
                    $error = 'This theme was not designed to be directly activated';

                    break;
                }

                $missing_parent = $this->missingParentTheme($theme_id);
                if (isset($missing_parent)) {
                    $error = sprintf('Impossible to activate this theme, the parent theme is missing: %s', $missing_parent);

                    break;
                }

                $theme = new Theme();
                $theme->setId($theme_id);
                $theme->setVersion($this->fs_themes[$theme_id]['version']);
                $theme->setName($this->fs_themes[$theme_id]['name']);
                $this->themeRepository->addTheme($theme);
                $this->db_themes[$theme_id] = $theme;
                break;

            case 'deactivate':
                if (!isset($crt_db_theme)) {
                    // the theme is already inactive
                    break;
                }

                // you can't deactivate the last theme
                if (count($this->db_themes) <= 1) {
                    $error = 'Impossible to deactivate this theme, you need at least one theme.';
                    break;
                }

                if ($this->userMapper->getDefaultTheme() === $theme_id) {
                    $other_themes = array_filter(array_keys($this->db_themes), fn ($id): bool => (string) $id !== $theme_id);
                    $this->userMapper->setDefaultTheme((string) reset($other_themes));
                }

                $this->themeRepository->deleteById($theme_id);
                unset($this->db_themes[$theme_id]);
                break;

            case 'delete':
                if (!empty($crt_db_theme)) {
                    $error = 'Deactivate this theme before deleting it.';
                    break;
                }

                if (!isset($this->fs_themes[$theme_id])) {
                    // nothing to do here
                    break;
                }

                $children = $this->getChildrenThemes($theme_id);
                if ((is_countable($children) ? count($children) : 0) > 0) {
                    $error = sprintf('Impossible to delete this theme. Other themes depends on it: %s', implode(', ', $children));
                    break;
                }

                new Filesystem()->remove($this->themes_root_path . '/' . $theme_id);
                break;
        }

        return $error;
    }

    public function missingParentTheme($theme_id)
    {
        $this->getFsThemes();

        if (!isset($this->fs_themes[$theme_id]['parent'])) {
            return null;
        }

        $parent = $this->fs_themes[$theme_id]['parent'];

        if ($parent === 'treflez') {
            return null;
        }

        if (!isset($this->fs_themes[$parent])) {
            return $parent;
        }

        return $this->missingParentTheme($parent);
    }

    /**
     * @return mixed[]
     */
    public function getChildrenThemes($theme_id): array
    {
        $children = [];

        foreach ($this->getFsThemes() as $test_child) {
            if (isset($test_child['parent']) && $test_child['parent'] == $theme_id) {
                $children[] = $test_child['name'];
            }
        }

        return $children;
    }

    public function getDbThemes()
    {
        if (!$this->db_themes_retrieved) {
            foreach ($this->themeRepository->findAll() as $theme) {
                $this->db_themes[$theme->getId()] = $theme;
            }

            $this->db_themes_retrieved = true;
        }

        return $this->db_themes;
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function getFsExtensions(): array
    {
        return $this->getFsThemes();
    }

    /**
     *  Get themes defined in the theme directory.
     *
     * @return array<string, mixed>
     */
    public function getFsThemes(): array
    {
        if (!$this->fs_themes_retrieved) {
            foreach (glob($this->themes_root_path . '/*') as $theme_dir) {
                if (!is_readable($theme_dir . '/' . self::CONFIG_FILE)) {
                    continue;
                }

                $this->getFsTheme(basename($theme_dir));
            }

            $this->fs_themes_retrieved = true;
        }

        return $this->fs_themes;
    }

    public function getFsTheme(string $theme_id): void
    {
        $path = $this->themes_root_path . '/' . $theme_id;
        $config_file = $path . '/' . self::CONFIG_FILE;

        $this->fs_themes[$theme_id] = self::loadThemeParameters($config_file, $theme_id, $this->themes_root_path);
    }

    /**
     * @return ThemeParameters
     */
    public static function loadThemeParameters(string $config_file, string $theme_id, string $themes_root_path): array
    {
        $theme = [
            'id' => $theme_id,
            'name' => $theme_id,
            'version' => '0',
            'uri' => '',
            'description' => '',
            'author' => '',
            'admin_uri' => false,
        ];

        $theme_data = Yaml::parse(file_get_contents($config_file));
        if (!empty($theme_data['uri']) && ($pos = strpos((string) $theme_data['uri'], 'extension_view.php?eid=')) !== false) {
            [, $extension] = explode('extension_view.php?eid=', (string) $theme_data['uri']);
            if (is_numeric($extension)) {
                $theme_data['extension'] = (int) $extension;
            }
        }

        $screenshot_path = $theme_id . '/screenshot.png';
        if (is_readable($themes_root_path . '/' . $screenshot_path)) {
            $theme['screenshot'] = 'themes/' . $screenshot_path;
        }

        return array_merge($theme, $theme_data);
    }

    /**
     * Sort fs_themes.
     */
    public function sortFsThemes($order = 'name'): void
    {
        if (!$this->fs_themes_retrieved) {
            $this->getFsThemes();
        }

        switch ($order) {
            case 'name':
                uasort($this->fs_themes, Utils::nameCompare(...));
                break;
            case 'status':
                $this->sortThemesByState();
                break;
            case 'author':
                uasort($this->fs_themes, $this->themeAuthorCompare(...));
                break;
            case 'id':
                uksort($this->fs_themes, strcasecmp(...));
                break;
        }
    }

    public function themeAuthorCompare(array $a, array $b): int
    {
        $r = strcasecmp((string) $a['author'], (string) $b['author']);
        if ($r == 0) {
            return Utils::nameCompare($a, $b);
        }

        return $r;
    }

    public function sortThemesByState(): void
    {
        uasort($this->fs_themes, Utils::nameCompare(...));

        $active_themes = [];
        $inactive_themes = [];
        $not_installed = [];

        foreach ($this->fs_themes as $theme_id => $theme) {
            if (isset($this->db_themes[$theme_id])) {
                $this->db_themes[$theme_id]['state'] == 'active' ?
                    $active_themes[$theme_id] = $theme : $inactive_themes[$theme_id] = $theme;
            } else {
                $not_installed[$theme_id] = $theme;
            }
        }

        $this->fs_themes = $active_themes + $inactive_themes + $not_installed;
    }
}
