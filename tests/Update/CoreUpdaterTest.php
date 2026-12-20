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

use App\Update\ArchiveExtractor;
use App\Update\CoreUpdater;
use App\Update\ObsoleteFileRemover;
use App\Update\UpdateCheckCache;
use App\Update\UpdateException;
use Override;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

class CoreUpdaterTest extends TestCase
{
    private const string UPDATE_URL = 'https://download.example.org/versions';

    private string $projectDir;

    #[Override]
    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir() . '/phyxo_core_' . bin2hex(random_bytes(6));
        new Filesystem()->mkdir($this->projectDir);
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->projectDir);
    }

    public function testMinorAndMajorUpgrades(): void
    {
        $updater = $this->createUpdater('6.0.1', false, [new JsonMockResponse([
            $this->version('7.0.0-rc1', 'rc'),
            $this->version('6.1.1'),
            $this->version('6.1.0'),
            $this->version('6.0.3'),
            $this->version('6.0.2'),
            $this->version('6.0.1'),
            ['version' => '6.0.4'],
        ])]);

        $upgrades = $updater->getAvailableUpgrades();

        $this->assertSame('6.0.3', $upgrades['minor']?->version);
        $this->assertSame('6.1.1', $upgrades['major']?->version);
        $this->assertSame('https://download.example.org/phyxo-6.1.1.zip', $upgrades['major']->href);
        $this->assertTrue($updater->isMajorUpgrade($upgrades['major']));
        $this->assertFalse($updater->isMajorUpgrade($upgrades['minor']));
    }

    public function testNoUpgradeForTheLastVersion(): void
    {
        $updater = $this->createUpdater('6.1.1', false, [new JsonMockResponse([$this->version('6.1.1'), $this->version('6.0.3')])]);

        $this->assertSame(['minor' => null, 'major' => null], $updater->getAvailableUpgrades());
        $this->assertNull($updater->findAvailableUpgrade('6.0.3'));
    }

    public function testDevelopmentVersionIsNotChecked(): void
    {
        $updater = $this->createUpdater('6.0.0-dev', false, []);

        $this->assertTrue($updater->isDevelopmentVersion());
        $this->assertSame(['minor' => null, 'major' => null], $updater->getAvailableUpgrades());
    }

    public function testUnreadableListThrowsAnUpdateException(): void
    {
        $updater = $this->createUpdater('6.0.0', false, [new MockResponse('', ['http_code' => 503])]);

        $this->expectException(UpdateException::class);

        $updater->getVersions();
    }

    public function testEnterUpdateModeRemovesTheOldUpdateCache(): void
    {
        $fs = new Filesystem();
        $fs->dumpFile($this->projectDir . '/var/cache/prod/6.0.0/update/old.php', '');

        $this->createUpdater('6.0.0', false, [])->enterUpdateMode();

        $this->assertFileExists($this->projectDir . '/.update.mode');
        $this->assertDirectoryDoesNotExist($this->projectDir . '/var/cache/prod/6.0.0/update');
    }

    public function testUpgradeNeedsTheUpdateMode(): void
    {
        $updater = $this->createUpdater('6.0.0', false, [new JsonMockResponse([$this->version('6.0.1')])]);
        $version = $updater->findAvailableUpgrade('6.0.1');
        $this->assertNotNull($version);

        $this->expectException(UpdateException::class);
        $this->expectExceptionMessageIsOrContains('not in update mode');

        $updater->upgrade($version);
    }

    public function testUpgradeReplacesTheFiles(): void
    {
        $fs = new Filesystem();
        $fs->dumpFile($this->projectDir . '/src/Kept.php', 'old');
        $fs->dumpFile($this->projectDir . '/src/Obsolete.php', 'old');
        $fs->dumpFile($this->projectDir . '/var/cache/prod/6.0.0/main/container.php', '');
        $fs->dumpFile($this->projectDir . '/var/cache/prod/6.0.0/update/container.php', '');
        $fs->dumpFile($this->projectDir . '/var/cache/prod/5.9.0/main/container.php', '');
        $fs->dumpFile($this->projectDir . '/var/cache/prod/main/container.php', '');
        $fs->dumpFile($this->projectDir . '/var/cache/prod/update/container.php', '');
        $fs->touch($this->projectDir . '/.update.mode');
        $archive = ZipBuilder::create($this->projectDir . '/../' . basename($this->projectDir) . '.zip', [
            'phyxo/' => '',
            'phyxo/src/Kept.php' => 'new',
            'phyxo/src/New.php' => 'new',
            'phyxo/install/obsolete.list' => "src/Obsolete.php\n../outside.php\n",
            'other/ignored.php' => '',
        ]);

        try {
            $updater = $this->createUpdater('6.0.0', true, [
                new JsonMockResponse([$this->version('6.0.1') + ['checksum' => strtoupper((string) md5_file($archive))]]),
                new MockResponse((string) file_get_contents($archive)),
            ]);
            $version = $updater->findAvailableUpgrade('6.0.1');
            $this->assertNotNull($version);

            $updater->upgrade($version);
        } finally {
            $fs->remove($archive);
        }

        $this->assertStringEqualsFile($this->projectDir . '/src/Kept.php', 'new');
        $this->assertStringEqualsFile($this->projectDir . '/src/New.php', 'new');
        $this->assertFileDoesNotExist($this->projectDir . '/src/Obsolete.php');
        $this->assertFileDoesNotExist($this->projectDir . '/other/ignored.php');
        // the cache of this request stays, every other one goes, those of the releases before 6.0 included
        $this->assertSame(['6.0.0'], array_values(array_diff(scandir($this->projectDir . '/var/cache/prod') ?: [], ['.', '..'])));
        $this->assertSame(['update'], array_values(array_diff(scandir($this->projectDir . '/var/cache/prod/6.0.0') ?: [], ['.', '..'])));
        $this->assertFileDoesNotExist($this->projectDir . '/.update.mode');
        $this->assertSame([], glob($this->projectDir . '/.phyxo-update-*') ?: []);
    }

    public function testArchiveWithAWrongChecksumIsRefused(): void
    {
        $fs = new Filesystem();
        $fs->dumpFile($this->projectDir . '/src/Kept.php', 'old');
        $fs->touch($this->projectDir . '/.update.mode');
        $archive = ZipBuilder::create($this->projectDir . '/archive.zip', ['phyxo/src/Kept.php' => 'new']);
        $updater = $this->createUpdater('6.0.0', true, [
            new JsonMockResponse([$this->version('6.0.1') + ['checksum' => md5('something else')]]),
            new MockResponse((string) file_get_contents($archive)),
        ]);
        $version = $updater->findAvailableUpgrade('6.0.1');
        $this->assertNotNull($version);

        try {
            $updater->upgrade($version);
            $this->fail('The archive must be refused.');
        } catch (UpdateException $exception) {
            $this->assertStringContainsString('checksum does not match', $exception->getMessage());
        }

        $this->assertStringEqualsFile($this->projectDir . '/src/Kept.php', 'old');
        $this->assertFileExists($this->projectDir . '/.update.mode');
    }

    public function testArchiveWithoutPhyxoDirectoryIsRefused(): void
    {
        new Filesystem()->touch($this->projectDir . '/.update.mode');
        $archive = ZipBuilder::create($this->projectDir . '/archive.zip', ['src/Kept.php' => 'new']);
        $updater = $this->createUpdater('6.0.0', true, [new JsonMockResponse([$this->version('6.0.1')]), new MockResponse((string) file_get_contents($archive))]);
        $version = $updater->findAvailableUpgrade('6.0.1');
        $this->assertNotNull($version);

        $this->expectException(UpdateException::class);
        $this->expectExceptionMessageIsOrContains('no directory phyxo');

        $updater->upgrade($version);
    }

    /**
     * @param list<MockResponse> $responses
     */
    private function createUpdater(string $coreVersion, bool $inUpdateMode, array $responses): CoreUpdater
    {
        $cacheDir = $this->projectDir . '/var/cache/prod/' . $coreVersion . '/' . ($inUpdateMode ? 'update/' : 'main/');

        return new CoreUpdater(
            new MockHttpClient($responses),
            new UpdateCheckCache(new TagAwareAdapter(new ArrayAdapter())),
            new ArchiveExtractor(false),
            new ObsoleteFileRemover($this->projectDir),
            self::UPDATE_URL,
            $coreVersion,
            $this->projectDir,
            $cacheDir,
            $this->projectDir . '/.update.mode',
        );
    }

    /**
     * @return array<string, string>
     */
    private function version(string $version, string $release = 'stable'): array
    {
        return ['version' => $version, 'release' => $release, 'href' => 'https://download.example.org/phyxo-' . $version . '.zip'];
    }
}
