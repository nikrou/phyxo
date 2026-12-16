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
use Exception;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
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

    private function createInstaller(): PhyxoInstaller
    {
        return new PhyxoInstaller('6.0.0', self::ROOT_PROJECT_DIR, self::ROOT_PROJECT_DIR . '/translations', 'treflez', 'phyxo_', $this->prophesize(TranslatorInterface::class)->reveal());
    }
}
