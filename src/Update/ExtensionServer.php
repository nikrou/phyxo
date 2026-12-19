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
use Phyxo\Conf;
use Phyxo\Functions\Utils;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class ExtensionServer
{
    private readonly string $pemUrl;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly UpdateCheckCache $cache,
        private readonly Conf $conf,
        #[Autowire('%pem_url%')]
        string $pemUrl,
        #[Autowire('%core_version%')]
        private readonly string $coreVersion,
    ) {
        $this->pemUrl = rtrim($pemUrl, '/');
    }

    /**
     * @param list<int> $includedIds
     * @param list<int> $excludedIds
     *
     * @return array<int, ServerRevision>
     */
    public function getLastRevisions(ExtensionCategory $category, string $lang, array $includedIds = [], array $excludedIds = []): array
    {
        $query = ['last_revision_only' => 'true', 'lang' => $lang, 'get_nb_downloads' => 'true'];
        if ($includedIds !== []) {
            $query['extension_include'] = implode(',', $includedIds);
        }

        if ($excludedIds !== []) {
            $query['extension_exclude'] = implode(',', $excludedIds);
        }

        $revisions = [];
        foreach ($this->getRevisions($category, $query) as $revision) {
            $revisions[$revision->extensionId] = $revision;
        }

        return $revisions;
    }

    /**
     * @param list<int> $extensionIds
     *
     * @return list<ServerRevision>
     */
    public function getAllRevisions(ExtensionCategory $category, array $extensionIds): array
    {
        if ($extensionIds === []) {
            return [];
        }

        return $this->getRevisions($category, ['extension_include' => implode(',', $extensionIds)]);
    }

    /**
     * The caller removes the returned temporary file.
     */
    public function downloadRevision(int $revisionId, string $origin): string
    {
        $archive = new Filesystem()->tempnam(sys_get_temp_dir(), 'phyxo_extension_', '.zip');

        try {
            $response = $this->httpClient->request('GET', $this->pemUrl . '/download.php', [
                'query' => ['rid' => $revisionId, 'origin' => $origin],
            ]);
            $content = $response->getContent();
        } catch (ExceptionInterface $exception) {
            unlink($archive);

            throw new UpdateException(sprintf('Cannot download the archive of revision %d: %s', $revisionId, $exception->getMessage()), 0, $exception);
        }

        if ($content === '') {
            unlink($archive);

            throw new UpdateException(sprintf('The archive of revision %d is empty.', $revisionId));
        }

        file_put_contents($archive, $content);

        return $archive;
    }

    public function getUploadUrl(int $extensionId, string $filename): string
    {
        return $this->pemUrl . '/upload/extension-' . $extensionId . '/' . $filename;
    }

    /**
     * @param array<string, string> $query
     *
     * @return list<ServerRevision>
     */
    private function getRevisions(ExtensionCategory $category, array $query): array
    {
        $categoryId = $this->getCategoryId($category);
        $versionIds = $this->getCompatibleVersionIds($categoryId);
        if ($versionIds === []) {
            return [];
        }

        $data = $this->getJson('/api/get_revision_list.php', array_merge($query, [
            'category_id' => $categoryId,
            'version' => implode(',', $versionIds),
            'format' => 'json',
        ]));

        return array_values(array_map(
            fn (array $revision): ServerRevision => ServerRevision::fromArray($revision, $this->pemUrl),
            array_filter($data, is_array(...))
        ));
    }

    /**
     * A development version takes the branch of the last version known by the extensions site.
     *
     * @return list<int>
     */
    private function getCompatibleVersionIds(string $categoryId): array
    {
        $versions = array_values(array_filter(
            $this->getJson('/api/get_version_list.php', ['category_id' => $categoryId, 'format' => 'json']),
            fn (mixed $version): bool => is_array($version) && isset($version['id'], $version['name']) && is_scalar($version['name'])
        ));

        $version = $this->coreVersion;
        if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) {
            if ($versions === []) {
                return [];
            }

            $version = (string) $versions[0]['name'];
        }

        $branch = Utils::getBranchFromVersion($version);
        $ids = [];
        foreach ($versions as $serverVersion) {
            if ($serverVersion['name'] === $branch || str_starts_with((string) $serverVersion['name'], $branch . '.')) {
                $ids[] = (int) $serverVersion['id'];
            }
        }

        return $ids;
    }

    private function getCategoryId(ExtensionCategory $category): string
    {
        $categoryId = $this->conf[$category->getCategoryConfigKey()];

        return is_scalar($categoryId) ? (string) $categoryId : '';
    }

    /**
     * @param array<string, string> $query
     *
     * @return array<mixed>
     */
    private function getJson(string $path, array $query): array
    {
        $url = $this->pemUrl . $path;

        return $this->cache->get($url, $query, function () use ($url, $query): array {
            try {
                return $this->httpClient->request('GET', $url, ['query' => $query])->toArray();
            } catch (ExceptionInterface $exception) {
                throw new UpdateException(sprintf('The extensions site cannot be reached: %s', $exception->getMessage()), 0, $exception);
            }
        });
    }
}
