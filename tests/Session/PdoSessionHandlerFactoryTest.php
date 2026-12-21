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

namespace App\Tests\Session;

use App\Session\PdoSessionHandlerFactory;
use Override;
use PDO;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class PdoSessionHandlerFactoryTest extends TestCase
{
    private string $databaseFile;

    #[Override]
    protected function setUp(): void
    {
        $this->databaseFile = new Filesystem()->tempnam(sys_get_temp_dir(), 'phyxo_session_', '.db');
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->databaseFile);
    }

    public function testAnOpenSessionDoesNotLockAnSqliteDatabase(): void
    {
        $handler = PdoSessionHandlerFactory::create('sqlite:///' . $this->databaseFile, 'phyxo_');
        $handler->createTable();
        $handler->open('', 'PHPSESSID');
        $handler->read('session-id');

        $connection = new PDO('sqlite:' . $this->databaseFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 1]);
        $connection->exec('CREATE TABLE written_during_the_request (id INTEGER)');

        $handler->write('session-id', 'data');
        $handler->close();

        $statement = $connection->query('SELECT sess_data FROM phyxo_sessions');
        $this->assertNotFalse($statement);
        $this->assertSame(['data'], $statement->fetchAll(PDO::FETCH_COLUMN));
    }
}
