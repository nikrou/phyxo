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

/*
 * Empties a test database (MySQL, PostgreSQL or SQLite) and creates its schema with the migrations, without booting
 * the application: the console commands need the configuration table, so they cannot run on an empty database.
 * The data (configuration, guest) is inserted by the Behat contexts before each scenario.
 *
 * Every table of the database is dropped, whatever its prefix: the name of the database (or of the SQLite file)
 * must contain "test".
 *
 * Usage: php tools/prepare_test_database.php <database-url> [<table-prefix>]
 *   php tools/prepare_test_database.php "sqlite:///$(pwd)/db/phyxo_test.db"
 */

use App\Doctrine\Migrations\DatabaseMigrator;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;

require dirname(__DIR__) . '/vendor/autoload.php';

if (!isset($argv[1])) {
    fwrite(STDERR, "Usage: php tools/prepare_test_database.php <database-url> [<table-prefix>]\n");
    exit(1);
}

$params = new DsnParser(['mysql' => 'pdo_mysql', 'pgsql' => 'pdo_pgsql', 'postgresql' => 'pdo_pgsql', 'sqlite' => 'pdo_sqlite'])->parse($argv[1]);

$database = basename((string) ($params['dbname'] ?? $params['path'] ?? ''));
if (!str_contains($database, 'test')) {
    fwrite(STDERR, sprintf("The name of the database (%s) does not contain \"test\": it is not emptied.\n", $database));
    exit(1);
}

$connection = DriverManager::getConnection($params);

$schemaManager = $connection->createSchemaManager();
$schemaManager->dropSchemaObjects($schemaManager->introspectSchema());

foreach (new DatabaseMigrator($connection, $argv[2] ?? 'phyxo_', dirname(__DIR__))->migrate() as $version) {
    echo $version, "\n";
}
