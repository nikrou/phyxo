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

namespace Phyxo\Update;

use App\DataMapper\UserMapper;
use Exception;
use PclZip;
use Phyxo\Extension\Extensions;
use Phyxo\Functions\Utils;
use Phyxo\Language\Languages;
use Phyxo\Plugin\Plugins;
use Phyxo\Theme\Themes;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\HttpClient;

class Updates
{
    /** @var array<int> */
    private array $versions = [];
    private array $version = [];
    private array $types = ['plugins' => 'plugins', 'themes' => 'themes', 'languages' => 'language'];
    private string $update_url;
    private string $pem_url;
    private array $missing = [];
    private bool $core_need_update = false;
    private array $extensions_need_update = [];

    public function __construct(
        private readonly UserMapper $userMapper,
        private readonly string $core_version,
        private readonly Plugins $plugins,
        private readonly Themes $themes,
        private readonly Languages $languages,
    ) {
    }

    public function setUpdateUrl(string $url): void
    {
        $this->update_url = $url;
    }

    public function setExtensionsURL(string $url): void
    {
        $this->pem_url = $url;
    }

    protected function getType(string $type): ?Extensions
    {
        return match ($type) {
            'plugins' => $this->plugins,
            'themes' => $this->themes,
            'languages' => $this->languages,
            default => null,
        };
    }

    public function getAllVersions()
    {
        try {
            $client = HttpClient::create(['headers' => ['User-Agent' => 'Phyxo']]);
            $response = $client->request('GET', $this->update_url);
            if ($response->getStatusCode() == 200 && $response->getContent()) {
                $this->versions = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);

                return $this->versions;
            }
        } catch (Exception $exception) {
            throw new Exception($exception->getMessage(), $exception->getCode(), $exception);
        }

        return null;
    }

    public function upgradeTo(string $version, string $release = 'stable'): void
    {
        if ($this->versions === []) {
            $this->getAllVersions();
        }

        foreach ($this->versions as $v) {
            if ($v['version'] === $version && $v['release'] === $release) {
                $this->version = $v;
            }
        }
    }

    public function removeObsoleteFiles(string $obsolete_file, string $root): void
    {
        if (!is_readable($obsolete_file)) {
            return;
        }

        $fs = new Filesystem();
        $old_files = file($obsolete_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($old_files as $old_file) {
            $path = $root . '/' . $old_file;
            if (is_writable($path)) {
                $fs->remove($path);
            } elseif (is_dir($path)) {
                $fs->remove($path);
            }
        }
    }

    public function download(string $zip_file): void
    {
        $fs = new Filesystem();
        $fs->mkdir(dirname($zip_file));

        try {
            $client = HttpClient::create(['headers' => ['User-Agent' => 'Phyxo']]);
            $response = $client->request('GET', $this->getFileURL());
            if ($response->getStatusCode() == 200 && $response->getContent()) {
                file_put_contents($zip_file, $response->getContent());
            }
        } catch (Exception $exception) {
            throw new Exception($exception->getMessage(), $exception->getCode(), $exception);
        }
    }

    public function getFileURL(): string
    {
        return $this->version['href'];
    }

    public function upgrade(string $zip_file): void
    {
        $zip = new PclZip($zip_file);
        $not_writable = [];
        $root = __DIR__ . '/../../../';

        foreach ($zip->listContent() as $file) {
            $filename = str_replace('phyxo/', '', (string) $file['filename']);
            if (!$this->isWritable($root . '/' . $filename)) {
                $not_writable[] = $filename;
            }
        }

        if ($not_writable !== []) {
            $message = 'Some files or directories are not writable';
            $message .= '<pre>' . implode("\n", $not_writable) . '</pre>';
            throw new Exception($message);
        }

        // @TODO: remove arobase ; extract try to make a touch on every file but sometimes failed.
        @$zip->extract(
            PCLZIP_OPT_PATH,
            __DIR__ . '/../../../',
            PCLZIP_OPT_REMOVE_PATH,
            'phyxo',
            PCLZIP_OPT_SET_CHMOD,
            0755,
            PCLZIP_OPT_REPLACE_NEWER
        );

        $this->resetOpcache();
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

    /**
     * A file the archive adds is written in the first of its parent directories that exists.
     */
    private function isWritable(string $path): bool
    {
        $path = rtrim($path, '/');
        while (!file_exists($path)) {
            $parent = dirname($path);
            if ($parent === $path) {
                return false;
            }

            $path = $parent;
        }

        return is_writable($path);
    }

    /**
     * Removes every cache directory but the one of the running request: those of the other releases, and those of the
     * releases before 5.0.1 (var/cache/<env>/main and update), which did not have one per release.
     */
    public function removeOtherCaches(string $cacheDir): void
    {
        $fs = new Filesystem();
        $releaseCacheDir = dirname(rtrim($cacheDir, '/'));
        $environmentCacheDir = dirname($releaseCacheDir);
        foreach (array_diff(scandir($environmentCacheDir) ?: [], ['.', '..', basename($releaseCacheDir)]) as $entry) {
            $fs->remove($environmentCacheDir . '/' . $entry);
        }

        if (rtrim($cacheDir, '/') !== $releaseCacheDir . '/main') {
            $fs->remove($releaseCacheDir . '/main');
        }
    }

    public function getServerExtensions(): false|array
    {
        $get_data = [
            'format' => 'json',
        ];

        // Retrieve PEM versions
        $versions_to_check = [];
        $url = $this->pem_url . '/api/get_version_list.php';

        try {
            $client = HttpClient::create(['headers' => ['User-Agent' => 'Phyxo']]);
            $response = $client->request('GET', $url, $get_data);
            if ($response->getStatusCode() == 200 && $response->getContent()) {
                $pem_versions = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
            } else {
                throw new Exception('Reponse from server is not readable');
            }

            $version = $this->core_version;
            if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) {
                $version = $pem_versions[0]['name'];
            }

            $branch = Utils::getBranchFromVersion($version);
            foreach ($pem_versions as $pem_version) {
                if (str_starts_with((string) $pem_version['name'], $branch)) {
                    $versions_to_check[] = $pem_version['id'];
                }
            }
        } catch (Exception $exception) {
            throw new Exception($exception->getMessage(), $exception->getCode(), $exception);
        }

        if ($versions_to_check === []) {
            return false;
        }

        // Extensions to check
        $ext_to_check = [];
        foreach (array_keys($this->types) as $type) {
            foreach ($this->getType($type)->getFsExtensions() as $ext) {
                if (isset($ext['extension'])) {
                    $ext_to_check[$ext['extension']] = $type;
                }
            }
        }

        // Retrieve PEM plugins infos
        $url = $this->pem_url . '/api/get_revision_list.php';
        $get_data = array_merge($get_data, [
            'last_revision_only' => 'true',
            'version' => implode(',', $versions_to_check),
            'lang' => $this->userMapper->getUser()->getLang(),
            'get_nb_downloads' => 'true',
            'format' => 'json',
        ]);
        $url .= '?' . http_build_query($get_data, '', '&');

        $post_data = [];
        if ($ext_to_check !== []) {
            $post_data['extension_include'] = implode(',', array_keys($ext_to_check));
        }

        try {
            $client = HttpClient::create(['headers' => ['User-Agent' => 'Phyxo']]);
            $response = $client->request('POST', $url, $post_data);
            if ($response->getStatusCode() == 200 && $response->getContent()) {
                $pem_exts = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
            } else {
                throw new Exception('Reponse from server is not readable');
            }

            if (!is_array($pem_exts)) {
                return [];
            }

            $servers = [];
            foreach ($pem_exts as $ext) {
                if (isset($ext_to_check[$ext['extension_id']])) {
                    $type = $ext_to_check[$ext['extension_id']];

                    if (!isset($servers[$type])) {
                        $servers[$type] = [];
                    }

                    $servers[$type][$ext['extension_id']] = $ext;

                    unset($ext_to_check[$ext['extension_id']]);
                }
            }

            $this->checkMissingExtensions($ext_to_check);

            return [];
        } catch (Exception $exception) {
            throw new Exception($exception->getMessage(), $exception->getCode(), $exception);
        }
    }

    public function checkCoreUpgrade(): void
    {
        if (preg_match('/(\d+\.\d+)\.(\d+)$/', $this->core_version, $matches)) {
            try {
                $client = HttpClient::create(['headers' => ['User-Agent' => 'Phyxo']]);
                $response = $client->request('GET', $this->update_url);
                if ($response->getStatusCode() == 200 && $response->getContent()) {
                    $all_versions = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
                }
            } catch (Exception $e) {
                throw new Exception($e->getMessage(), $e->getCode(), $e);
            }

            if (!empty($all_versions)) {
                $new_version = trim((string) $all_versions[0]['version']);
                $this->core_need_update = version_compare($this->core_version, $new_version, '<');
            }
        }
    }

    // Check all extensions upgrades
    public function checkExtensions(array $updates_ignored = []): false|array
    {
        if (!$this->getServerExtensions()) {
            return false;
        }

        foreach ($this->types as $type) {
            $ignore_list = [];

            foreach ($this->getType($type)->getFsExtensions() as $ext_id => $fs_ext) {
                if (isset($fs_ext['extension'], $this->getServerExtensions()[$fs_ext['extension']])) {
                    $ext_info = $this->getServerExtensions()[$fs_ext['extension']];

                    if (!version_compare($fs_ext['version'], $ext_info['revision_name'], '>=')) {
                        if (in_array($ext_id, $updates_ignored[$type])) {
                            $ignore_list[] = $ext_id;
                        } else {
                            $this->extensions_need_update[$type][$ext_id] = $ext_info['revision_name'];
                        }
                    }
                }
            }

            $updates_ignored[$type] = $ignore_list;
        }

        return $updates_ignored;
    }

    // Check if extension have been upgraded since last check
    public function checkUpdatedExtensions(array $updates_ignored = []): array|false|null
    {
        foreach ($this->types as $type) {
            if (!empty($this->extensions_need_update[$type])) {
                foreach ($this->getType($type)->getFsExtensions() as $ext_id => $fs_ext) {
                    if (isset($this->extensions_need_update[$type][$ext_id])
                        && version_compare($fs_ext['version'], $this->extensions_need_update[$type][$ext_id], '>=')) {
                        // Extension have been upgraded
                        return $this->checkExtensions($updates_ignored);
                    }
                }
            }
        }

        return null;
    }

    protected function checkMissingExtensions($missing)
    {
        foreach ($missing as $id => $type) {
            $default = 'default_' . $type;
            foreach ($this->getType($type)->getFsExtensions() as $ext_id => $ext) {
                if (isset($ext['extension']) && $id == $ext['extension'] && !in_array($ext_id, $this->$default)) {
                    $this->missing[$type][] = $ext;
                    break;
                }
            }
        }
    }

    public function isCoreNeedUpdate(): bool
    {
        return $this->core_need_update;
    }

    public function isExtensionsNeedUpdate(): array
    {
        return $this->extensions_need_update;
    }
}
