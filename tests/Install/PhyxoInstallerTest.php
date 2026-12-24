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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\Translation\TranslatorInterface;

class PhyxoInstallerTest extends TestCase
{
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
            $installer = new PhyxoInstaller('5.0.4', $rootDir, $projectDir . '/translations', 'treflez', 'phyxo_', $this->createStub(TranslatorInterface::class));
            $installer->installDatabase(['db_layer' => 'sqlite', 'db_name' => $databaseName, 'db_user' => '', 'db_password' => '', 'db_host' => '', 'db_prefix' => 'gallery_']);
            $variables = new Dotenv()->parse((string) file_get_contents($rootDir . '/.env.local.tmp'));
        } finally {
            $filesystem->remove($rootDir);
        }

        $this->assertSame(['DATABASE_URL' => sprintf('sqlite:///%s/db/%s', $rootDir, $databaseName), 'DATABASE_PREFIX' => 'gallery_'], $variables);
    }
}
