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
use App\Update\ExtensionServer;
use App\Update\UpdateCheckCache;
use App\Update\UpdateException;
use Override;
use PHPUnit\Framework\TestCase;
use Phyxo\Conf;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

class ExtensionServerTest extends TestCase
{
    use ProphecyTrait;

    private const string PEM_URL = 'https://ext.example.org';

    /** @var list<string> */
    private array $requestedUrls = [];

    private UpdateCheckCache $cache;

    #[Override]
    protected function setUp(): void
    {
        $this->cache = new UpdateCheckCache(new TagAwareAdapter(new ArrayAdapter()));
    }

    public function testLastRevisionsAreThoseOfTheVersionsOfTheBranch(): void
    {
        $server = $this->createServer('6.0.2', [
            new JsonMockResponse([['id' => '31', 'name' => '6.1.0'], ['id' => '30', 'name' => '6.0.1'], ['id' => '29', 'name' => '6.0'], ['id' => '28', 'name' => '6.01.0'], ['id' => '20', 'name' => '5.0.0']]),
            new JsonMockResponse([$this->revision(12, 'Plugin 12', 101, '1.2.0'), $this->revision(15, 'Plugin 15', 150, '2.0.0'), 'not a revision']),
        ]);

        $revisions = $server->getLastRevisions(ExtensionCategory::PLUGINS, 'fr', [12, 15]);

        $this->assertSame([12, 15], array_keys($revisions));
        $this->assertSame('1.2.0', $revisions[12]->revisionName);
        $this->assertSame(101, $revisions[12]->revisionId);
        $this->assertSame('Author', $revisions[12]->authorName);
        $this->assertSame(42, $revisions[12]->downloads);
        $this->assertSame(self::PEM_URL . '/extension_view.php?eid=12', $revisions[12]->extensionUrl);

        $this->assertStringStartsWith(self::PEM_URL . '/api/get_version_list.php?', $this->requestedUrls[0]);
        $this->assertStringContainsString('category_id=2', $this->requestedUrls[0]);
        $query = $this->getQuery($this->requestedUrls[1]);
        $this->assertSame('30,29', $query['version']);
        $this->assertSame('12,15', $query['extension_include']);
        $this->assertSame('2', $query['category_id']);
        $this->assertSame('true', $query['last_revision_only']);
        $this->assertSame('fr', $query['lang']);
        $this->assertArrayNotHasKey('extension_exclude', $query);
    }

    public function testDevelopmentVersionTakesTheBranchOfTheLastVersion(): void
    {
        $server = $this->createServer('6.1.0-dev', [
            new JsonMockResponse([['id' => '31', 'name' => '6.0.1'], ['id' => '30', 'name' => '6.0.0'], ['id' => '20', 'name' => '5.0.0']]),
            new JsonMockResponse([]),
        ]);

        $this->assertSame([], $server->getLastRevisions(ExtensionCategory::THEMES, 'en', [], [3, 4]));

        $query = $this->getQuery($this->requestedUrls[1]);
        $this->assertSame('31,30', $query['version']);
        $this->assertSame('3', $query['category_id']);
        $this->assertSame('3,4', $query['extension_exclude']);
    }

    public function testNoRevisionWhenNoVersionOfTheBranchIsKnown(): void
    {
        $server = $this->createServer('7.0.0', [new JsonMockResponse([['id' => '30', 'name' => '6.0.0']])]);

        $this->assertSame([], $server->getLastRevisions(ExtensionCategory::LANGUAGES, 'en'));
        $this->assertCount(1, $this->requestedUrls);
    }

    public function testUnreachableSiteThrowsAnUpdateException(): void
    {
        $server = $this->createServer('6.0.0', [new MockResponse('', ['http_code' => 500])]);

        $this->expectException(UpdateException::class);
        $this->expectExceptionMessageIsOrContains('The extensions site cannot be reached');

        $server->getLastRevisions(ExtensionCategory::PLUGINS, 'en');
    }

    public function testInvalidJsonThrowsAnUpdateException(): void
    {
        $server = $this->createServer('6.0.0', [new MockResponse('<html>')]);

        $this->expectException(UpdateException::class);

        $server->getLastRevisions(ExtensionCategory::PLUGINS, 'en');
    }

    public function testAnswersAreKeptUntilTheCacheIsInvalidated(): void
    {
        $versions = new JsonMockResponse([['id' => '30', 'name' => '6.0.0']]);
        $server = $this->createServer('6.0.0', [
            $versions,
            new JsonMockResponse([$this->revision(12, 'Plugin 12', 101, '1.2.0')]),
            new JsonMockResponse([['id' => '30', 'name' => '6.0.0']]),
            new JsonMockResponse([$this->revision(12, 'Plugin 12', 102, '1.3.0')]),
        ]);

        $firstAnswer = $server->getLastRevisions(ExtensionCategory::PLUGINS, 'en', [12]);
        $secondAnswer = $server->getLastRevisions(ExtensionCategory::PLUGINS, 'en', [12]);
        $this->assertSame('1.2.0', $firstAnswer[12]->revisionName);
        $this->assertSame('1.2.0', $secondAnswer[12]->revisionName);
        $this->assertCount(2, $this->requestedUrls);

        $this->cache->invalidate();

        $this->assertSame('1.3.0', $server->getLastRevisions(ExtensionCategory::PLUGINS, 'en', [12])[12]->revisionName);
        $this->assertCount(4, $this->requestedUrls);
    }

    public function testFailuresAreNotKept(): void
    {
        $server = $this->createServer('6.0.0', [
            new MockResponse('', ['http_code' => 500]),
            new JsonMockResponse([['id' => '30', 'name' => '6.0.0']]),
            new JsonMockResponse([]),
        ]);

        try {
            $server->getLastRevisions(ExtensionCategory::PLUGINS, 'en');
            $this->fail('The first request must fail.');
        } catch (UpdateException) {
        }

        $this->assertSame([], $server->getLastRevisions(ExtensionCategory::PLUGINS, 'en'));
        $this->assertCount(3, $this->requestedUrls);
    }

    public function testDownloadRevisionWritesTheArchiveInATemporaryFile(): void
    {
        $server = $this->createServer('6.0.0', [new MockResponse('zip content')]);

        $archive = $server->downloadRevision(101, 'phyxo_install');

        try {
            $this->assertStringEqualsFile($archive, 'zip content');
            $this->assertSame(self::PEM_URL . '/download.php?rid=101&origin=phyxo_install', $this->requestedUrls[0]);
        } finally {
            unlink($archive);
        }
    }

    public function testTrailingSlashOfTheSiteUrlIsIgnored(): void
    {
        $server = $this->createServer('6.0.0', [new JsonMockResponse([])], self::PEM_URL . '/');

        $this->assertSame([], $server->getLastRevisions(ExtensionCategory::PLUGINS, 'en'));
        $this->assertStringStartsWith(self::PEM_URL . '/api/get_version_list.php?', $this->requestedUrls[0]);
        $this->assertSame(self::PEM_URL . '/upload/extension-12/thumbnail.jpg', $server->getUploadUrl(12, 'thumbnail.jpg'));
    }

    public function testFailedDownloadLeavesNoFile(): void
    {
        $server = $this->createServer('6.0.0', [new MockResponse('', ['http_code' => 404])]);
        $before = glob(sys_get_temp_dir() . '/phyxo_extension_*') ?: [];

        try {
            $server->downloadRevision(101, 'phyxo_install');
            $this->fail('The download must fail.');
        } catch (UpdateException) {
        }

        $this->assertSame($before, glob(sys_get_temp_dir() . '/phyxo_extension_*') ?: []);
    }

    /**
     * @param list<MockResponse> $responses
     */
    private function createServer(string $coreVersion, array $responses, string $pemUrl = self::PEM_URL): ExtensionServer
    {
        $conf = $this->prophesize(Conf::class);
        $conf->offsetGet('pem_plugins_category')->willReturn(2);
        $conf->offsetGet('pem_themes_category')->willReturn(3);
        $conf->offsetGet('pem_languages_category')->willReturn(1);

        $client = new MockHttpClient(function (string $method, string $url) use (&$responses): MockResponse {
            $this->requestedUrls[] = $url;

            return array_shift($responses) ?? new MockResponse('', ['http_code' => 500]);
        });

        return new ExtensionServer($client, $this->cache, $conf->reveal(), $pemUrl, $coreVersion);
    }

    /**
     * @return array<string, mixed>
     */
    private function revision(int $extensionId, string $name, int $revisionId, string $revisionName): array
    {
        return [
            'extension_id' => (string) $extensionId,
            'extension_name' => $name,
            'extension_description' => 'Description',
            'revision_id' => (string) $revisionId,
            'revision_name' => $revisionName,
            'revision_description' => 'Changes',
            'revision_date' => '2026-11-02 10:00:00',
            'author_name' => 'Author',
            'extension_nb_downloads' => '42',
            'download_url' => self::PEM_URL . '/download.php?rid=' . $revisionId,
        ];
    }

    /**
     * @return array<int|string, string>
     */
    private function getQuery(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return array_map(strval(...), array_filter($query, is_string(...)));
    }
}
