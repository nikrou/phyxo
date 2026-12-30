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

namespace App\Tests\Install;

use App\Install\PhyxoInstaller;
use App\Services\ThemeAssetsPublisher;
use App\Utils\DirectoryManager;
use Exception;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\Translation\TranslatorInterface;

class PhyxoInstallerTest extends TestCase
{
    use ProphecyTrait;

    private const string ROOT_PROJECT_DIR = '/var/www/phyxo';

    /**
     * @return iterable<string, array{string, array<string, int|string>}>
     */
    public static function dsnProvider(): iterable
    {
        yield 'mysql' => [
            'mysql://root:se%40cret@127.0.0.1:3306/phyxo?serverVersion=5.7',
            ['driver' => 'pdo_mysql', 'host' => '127.0.0.1', 'user' => 'root', 'password' => 'se@cret', 'dbname' => 'phyxo', 'serverVersion' => '5.7', 'port' => 3306],
        ];

        yield 'postgresql scheme' => [
            'postgresql://phyxo:phyxo@127.0.0.1:5432/phyxo?serverVersion=16&charset=utf8',
            ['driver' => 'pdo_pgsql', 'host' => '127.0.0.1', 'user' => 'phyxo', 'password' => 'phyxo', 'dbname' => 'phyxo', 'serverVersion' => '16', 'charset' => 'utf8', 'port' => 5432],
        ];

        yield 'pgsql scheme' => [
            'pgsql://phyxo:phyxo@localhost/phyxo',
            ['driver' => 'pdo_pgsql', 'host' => 'localhost', 'user' => 'phyxo', 'password' => 'phyxo', 'dbname' => 'phyxo'],
        ];

        // as for Doctrine, an absolute path after "sqlite:///"
        yield 'sqlite, absolute path' => [
            'sqlite:////var/lib/phyxo/phyxo.db',
            ['driver' => 'pdo_sqlite', 'path' => '/var/lib/phyxo/phyxo.db'],
        ];

        yield 'sqlite, path in the project' => [
            'sqlite:///%kernel.project_dir%/db/phyxo.db',
            ['driver' => 'pdo_sqlite', 'path' => self::ROOT_PROJECT_DIR . '/db/phyxo.db'],
        ];
    }

    /**
     * @param array<string, int|string> $expected
     */
    #[DataProvider('dsnProvider')]
    public function testGetConnectionParamsFromDsn(string $dsn, array $expected): void
    {
        $this->assertEquals($expected, $this->createInstaller()->getConnectionParamsFromDsn($dsn));
    }

    public function testGetConnectionParamsFromDsnRejectsAnUnsupportedScheme(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageIsOrContains('Unsupported database URL scheme "oci8"');

        $this->createInstaller()->getConnectionParamsFromDsn('oci8://user:secret@localhost/phyxo');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function databaseNames(): iterable
    {
        yield 'command' => ['phyxo$(echo executed).db'];
        yield 'variable' => ['phyxo$PATH.db'];
        yield 'quotes and backslash' => ['phy"xo\'s\\n.db'];
    }

    #[DataProvider('databaseNames')]
    public function testTheConfigurationFileKeepsTheDatabaseNameAsTyped(string $databaseName): void
    {
        $projectDir = dirname(__DIR__, 2);
        $rootDir = sprintf('%s/phyxo_installer_%s', sys_get_temp_dir(), bin2hex(random_bytes(6)));
        $filesystem = new Filesystem();
        $filesystem->mkdir($rootDir . '/db');
        $filesystem->symlink($projectDir . '/install', $rootDir . '/install');
        $filesystem->symlink($projectDir . '/src', $rootDir . '/src');

        try {
            $installer = new PhyxoInstaller('6.0.0', $rootDir, $projectDir . '/translations', 'treflez', 'phyxo_', $this->createStub(TranslatorInterface::class), $this->createPublisher($rootDir));
            $installer->installDatabase(['db_layer' => 'sqlite', 'db_name' => $databaseName, 'db_user' => '', 'db_password' => '', 'db_host' => '', 'db_prefix' => 'gallery_']);
            $variables = new Dotenv()->parse((string) file_get_contents($rootDir . '/.env.local.tmp'));
        } finally {
            $filesystem->remove($rootDir);
        }

        $this->assertSame(['DATABASE_URL' => sprintf('sqlite:///%s/db/%s', $rootDir, $databaseName), 'DATABASE_PREFIX' => 'gallery_'], $variables);
    }

    public function testTheAssetsOfTheDefaultThemeArePublished(): void
    {
        $projectDir = dirname(__DIR__, 2);
        $rootDir = sprintf('%s/phyxo_installer_%s', sys_get_temp_dir(), bin2hex(random_bytes(6)));
        $filesystem = new Filesystem();
        $filesystem->mkdir($rootDir . '/db');
        $filesystem->symlink($projectDir . '/install', $rootDir . '/install');
        $filesystem->symlink($projectDir . '/src', $rootDir . '/src');
        $filesystem->dumpFile($rootDir . '/themes/treflez/build/manifest.json', '{}');
        $filesystem->dumpFile($rootDir . '/themes/other/build/manifest.json', '{}');

        try {
            $installer = new PhyxoInstaller('6.0.0', $rootDir, $projectDir . '/translations', 'treflez', 'phyxo_', $this->createStub(TranslatorInterface::class), $this->createPublisher($rootDir));
            $installer->installDatabase(['db_layer' => 'sqlite', 'db_name' => 'phyxo.db', 'db_user' => '', 'db_password' => '', 'db_host' => '', 'db_prefix' => 'phyxo_']);

            $this->assertFileExists($rootDir . '/public/themes/treflez/manifest.json');
            $this->assertFileDoesNotExist($rootDir . '/public/themes/other');
        } finally {
            $filesystem->remove($rootDir);
        }
    }

    private function createInstaller(): PhyxoInstaller
    {
        return new PhyxoInstaller('6.0.0', self::ROOT_PROJECT_DIR, self::ROOT_PROJECT_DIR . '/translations', 'treflez', 'phyxo_', $this->prophesize(TranslatorInterface::class)->reveal(), $this->createPublisher(self::ROOT_PROJECT_DIR));
    }

    private function createPublisher(string $rootDir): ThemeAssetsPublisher
    {
        $filesystem = new Filesystem();

        return new ThemeAssetsPublisher(new DirectoryManager($filesystem), $filesystem, $rootDir . '/themes', $rootDir . '/public/themes');
    }
}
