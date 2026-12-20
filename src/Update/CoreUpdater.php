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

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;

/**
 * update_url gives a JSON list of {version, release, href, checksum}, the last version first; checksum, the MD5 of the
 * archive, is optional. Phyxo 5.0 reads the same list and archives (one directory "phyxo"): their format must be kept.
 *
 * The update runs while the site is in update mode (file .update.mode, see public/index.php): the kernel then uses its
 * own cache directory. Each release has its own cache directories (see Kernel::getReleaseCacheDir()): those of the
 * other releases, the one just replaced included, are removed once the files are replaced. The migrations are applied
 * by the first request after the update (SchemaUpgradeSubscriber).
 */
class CoreUpdater
{
    private const string ARCHIVE_ROOT = 'phyxo/';
    private const string OBSOLETE_LIST = 'install/obsolete.list';

    private readonly Filesystem $fs;

    /** @var list<CoreVersion>|null */
    private ?array $versions = null;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly UpdateCheckCache $cache,
        private readonly ArchiveExtractor $extractor,
        #[Autowire('%update_url%')]
        private readonly string $updateUrl,
        #[Autowire('%core_version%')]
        private readonly string $coreVersion,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        #[Autowire('%kernel.cache_dir%')]
        private readonly string $cacheDir,
        #[Autowire('%update_mode%')]
        private readonly string $updateModeFile,
    ) {
        $this->fs = new Filesystem();
    }

    public function getCurrentVersion(): string
    {
        return $this->coreVersion;
    }

    public function isDevelopmentVersion(): bool
    {
        return !preg_match('/^\d+\.\d+\.\d+$/', $this->coreVersion);
    }

    /**
     * @return list<CoreVersion>
     */
    public function getVersions(): array
    {
        if ($this->versions !== null) {
            return $this->versions;
        }

        $data = $this->cache->get($this->updateUrl, [], function (): array {
            try {
                return $this->httpClient->request('GET', $this->updateUrl)->toArray();
            } catch (ExceptionInterface $exception) {
                throw new UpdateException(sprintf('The list of the versions of Phyxo cannot be read: %s', $exception->getMessage()), 0, $exception);
            }
        });

        $versions = [];
        foreach ($data as $entry) {
            if (!is_array($entry) || !isset($entry['version'], $entry['href']) || !is_string($entry['version']) || !is_string($entry['href'])) {
                continue;
            }

            if (isset($entry['release']) && $entry['release'] !== 'stable') {
                continue;
            }

            $checksum = isset($entry['checksum']) && is_string($entry['checksum']) && $entry['checksum'] !== '' ? strtolower($entry['checksum']) : null;
            $versions[] = new CoreVersion(trim($entry['version']), $entry['href'], $checksum);
        }

        return $this->versions = $versions;
    }

    /**
     * "minor": the last version of the branch of this version; "major": the last version, when its branch is newer.
     *
     * @return array{minor: ?CoreVersion, major: ?CoreVersion}
     */
    public function getAvailableUpgrades(): array
    {
        $upgrades = ['minor' => null, 'major' => null];
        if ($this->isDevelopmentVersion()) {
            return $upgrades;
        }

        $currentBranch = new CoreVersion($this->coreVersion, '')->getBranch();
        foreach ($this->getVersions() as $version) {
            if (!version_compare($this->coreVersion, $version->version, '<')) {
                continue;
            }

            $type = $version->getBranch() === $currentBranch ? 'minor' : 'major';
            if ($upgrades[$type] === null || version_compare($upgrades[$type]->version, $version->version, '<')) {
                $upgrades[$type] = $version;
            }
        }

        return $upgrades;
    }

    public function findAvailableUpgrade(string $version): ?CoreVersion
    {
        foreach ($this->getAvailableUpgrades() as $upgrade) {
            if ($upgrade !== null && $upgrade->version === $version) {
                return $upgrade;
            }
        }

        return null;
    }

    public function isMajorUpgrade(CoreVersion $version): bool
    {
        return $version->getBranch() !== new CoreVersion($this->coreVersion, '')->getBranch();
    }

    public function isUpdateModeActive(): bool
    {
        return $this->normalize($this->cacheDir) === $this->normalize($this->getUpdateCacheDir());
    }

    public function enterUpdateMode(): void
    {
        if ($this->isUpdateModeActive()) {
            return;
        }

        // left by a previous update, it was built from the code of that time
        $this->fs->remove($this->getUpdateCacheDir());
        $this->fs->touch($this->updateModeFile);
    }

    public function upgrade(CoreVersion $version): void
    {
        if (!$this->isUpdateModeActive()) {
            throw new UpdateException('The site is not in update mode, reload the update page.');
        }

        $archive = $this->download($version);

        try {
            $this->extract($archive);
        } finally {
            $this->fs->remove($archive);
        }

        $this->resetOpcache();
        $this->removeObsoleteFiles();
        $this->cache->invalidate();
        $this->removeOtherCaches();
        $this->fs->remove($this->updateModeFile);
    }

    /**
     * Otherwise, for opcache.revalidate_freq seconds (2 by default), the next requests run the scripts compiled before
     * the files were replaced, mixed with the new ones: the redirection following the update falls in that window.
     */
    private function resetOpcache(): void
    {
        if (function_exists('opcache_reset') && in_array(ini_get('opcache.restrict_api'), ['', false], true)) {
            opcache_reset();
        }
    }

    private function download(CoreVersion $version): string
    {
        $archive = $this->fs->tempnam(sys_get_temp_dir(), 'phyxo_', '.zip');

        try {
            $content = $this->httpClient->request('GET', $version->href)->getContent();
        } catch (ExceptionInterface $exception) {
            $this->fs->remove($archive);

            throw new UpdateException(sprintf('The archive of Phyxo %s cannot be downloaded: %s', $version->version, $exception->getMessage()), 0, $exception);
        }

        $this->fs->dumpFile($archive, $content);

        if ($version->checksum !== null && !hash_equals($version->checksum, (string) md5_file($archive))) {
            $this->fs->remove($archive);

            throw new UpdateException(sprintf('The archive of Phyxo %s is corrupted: its checksum does not match.', $version->version));
        }

        return $archive;
    }

    private function extract(string $archive): void
    {
        $files = array_values(array_filter($this->extractor->listFiles($archive), fn (string $entry): bool => str_starts_with($entry, self::ARCHIVE_ROOT)));
        if ($files === []) {
            throw new UpdateException(sprintf('The archive has no directory %s.', rtrim(self::ARCHIVE_ROOT, '/')));
        }

        $notWritable = [];
        foreach ($files as $file) {
            $path = substr($file, strlen(self::ARCHIVE_ROOT));
            if (!$this->isWritable($this->projectDir . '/' . $path)) {
                $notWritable[] = $path;
            }
        }

        if ($notWritable !== []) {
            throw new UpdateException(sprintf('Some files or directories are not writable: %s', implode(', ', $notWritable)));
        }

        $workDir = $this->projectDir . '/.phyxo-update-' . bin2hex(random_bytes(8));
        $this->fs->mkdir($workDir);

        try {
            $this->extractor->extract($archive, $workDir, self::ARCHIVE_ROOT);
            $this->fs->mirror($workDir . '/' . self::ARCHIVE_ROOT, $this->projectDir, null, ['override' => true]);
        } catch (Throwable $exception) {
            throw new UpdateException(sprintf('The files of Phyxo cannot be replaced: %s', $exception->getMessage()), 0, $exception);
        } finally {
            $this->fs->remove($workDir);
        }
    }

    private function isWritable(string $path): bool
    {
        while (!file_exists($path)) {
            $parent = dirname($path);
            if ($parent === $path) {
                return false;
            }

            $path = $parent;
        }

        return is_writable($path);
    }

    private function removeObsoleteFiles(): void
    {
        $list = $this->projectDir . '/' . self::OBSOLETE_LIST;
        if (!is_readable($list)) {
            return;
        }

        foreach (file($list, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $path) {
            $path = trim($path);
            if (ArchiveExtractor::isSafePath($path)) {
                $this->fs->remove($this->projectDir . '/' . $path);
            }
        }
    }

    /**
     * Everything but the cache directory of this request: the cache of the release just replaced, and those left by
     * older releases (before 6.0, var/cache/<env>/main and update).
     */
    private function removeOtherCaches(): void
    {
        $releaseCacheDir = $this->getReleaseCacheDir();
        $environmentCacheDir = dirname($releaseCacheDir);
        foreach (array_diff(scandir($environmentCacheDir) ?: [], ['.', '..', basename($releaseCacheDir)]) as $entry) {
            $this->fs->remove($environmentCacheDir . '/' . $entry);
        }

        $this->fs->remove($releaseCacheDir . '/main');
    }

    private function getReleaseCacheDir(): string
    {
        return dirname($this->normalize($this->cacheDir));
    }

    private function getUpdateCacheDir(): string
    {
        return $this->getReleaseCacheDir() . '/update';
    }

    private function normalize(string $path): string
    {
        return rtrim($path, '/');
    }
}
