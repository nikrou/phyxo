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

namespace App\Services;

use App\Utils\DirectoryManager;
use InvalidArgumentException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * public/themes gives access to the directory build/ of the themes in use, and of no other theme.
 */
class ThemeAssetsPublisher
{
    public function __construct(
        private readonly DirectoryManager $directoryManager,
        private readonly Filesystem $filesystem,
        private readonly string $themesDir,
        private readonly string $publicThemesDir,
    ) {
    }

    /**
     * @param DirectoryManager::METHOD_* $method
     *
     * @return DirectoryManager::METHOD_*|null the method used, null for a theme without assets
     */
    public function publish(string $themeId, string $method = DirectoryManager::METHOD_RELATIVE_SYMLINK, ?string $publicThemesDir = null): ?string
    {
        $buildDir = $this->getBuildDir($themeId);
        if (!is_dir($buildDir)) {
            return null;
        }

        $publicDir = ($publicThemesDir ?? $this->publicThemesDir) . '/' . $themeId;
        if ($method === DirectoryManager::METHOD_RELATIVE_SYMLINK && $this->isRelativeLinkTo($publicDir, $buildDir)) {
            return $method;
        }

        $this->filesystem->remove($publicDir);

        return match ($method) {
            DirectoryManager::METHOD_RELATIVE_SYMLINK => $this->directoryManager->relativeSymlinkWithFallback($buildDir, $publicDir),
            DirectoryManager::METHOD_ABSOLUTE_SYMLINK => $this->directoryManager->absoluteSymlinkWithFallback($buildDir, $publicDir),
            DirectoryManager::METHOD_COPY => $this->directoryManager->hardCopy($buildDir, $publicDir),
        };
    }

    /**
     * @param list<string> $themeIds the only themes to keep
     */
    public function synchronize(array $themeIds): void
    {
        foreach ($themeIds as $themeId) {
            $this->publish($themeId);
        }

        $this->removeOthers($themeIds);
    }

    /**
     * @param list<string> $themeIds the only themes to keep
     */
    public function removeOthers(array $themeIds, ?string $publicThemesDir = null): void
    {
        foreach (glob(($publicThemesDir ?? $this->publicThemesDir) . '/*') ?: [] as $publicDir) {
            $name = basename($publicDir);
            // a directory that is neither a link nor the copy of a theme was not added by Phyxo
            if (!in_array($name, $themeIds, true) && (is_link($publicDir) || is_dir($this->themesDir . '/' . $name))) {
                $this->filesystem->remove($publicDir);
            }
        }
    }

    private function getBuildDir(string $themeId): string
    {
        if (in_array($themeId, ['', '.', '..'], true) || $themeId !== basename($themeId)) {
            throw new InvalidArgumentException(sprintf('Invalid theme id "%s".', $themeId));
        }

        return $this->themesDir . '/' . $themeId . '/build';
    }

    private function isRelativeLinkTo(string $link, string $directory): bool
    {
        return is_link($link) && !$this->filesystem->isAbsolutePath((string) readlink($link)) && realpath($link) === realpath($directory);
    }
}
