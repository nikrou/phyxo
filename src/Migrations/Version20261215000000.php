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

namespace App\Migrations;

use App\Doctrine\Migrations\AbstractPhyxoMigration;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Override;

/**
 * Schema of Phyxo 5.0.0, created by the installer of that release from the SQL files of schema-5.0.0.
 *
 * Existing 5.0 installations already have it: DatabaseMigrator marks it as executed without running it.
 * Frozen: never change it nor its SQL files, write a new migration instead.
 */
final class Version20261215000000 extends AbstractPhyxoMigration
{
    private const string DEFAULT_PREFIX = 'phyxo_';

    #[Override]
    public function getDescription(): string
    {
        return 'Schema of Phyxo 5.0.0';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $engine = match (true) {
            $this->platform instanceof AbstractMySQLPlatform => 'mysql',
            $this->platform instanceof PostgreSQLPlatform => 'pgsql',
            $this->platform instanceof SQLitePlatform => 'sqlite',
            default => null,
        };
        $this->abortIf($engine === null, sprintf('Database platform "%s" is not supported.', $this->platform::class));

        foreach ($this->getQueries(sprintf('%s/schema-5.0.0/%s.sql', __DIR__, $engine), $engine === 'mysql') as $query) {
            $this->addSql($query);
        }
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('The initial schema cannot be removed: drop the tables by hand.');
    }

    /**
     * Queries of the file, as the 5.0 installer ran them: no comments, no "DROP TABLE", the prefix of the installation
     * and, for MySQL, the character set of the tables.
     *
     * @return list<string>
     */
    private function getQueries(string $file, bool $isMySQL): array
    {
        $queries = [];
        $query = '';
        foreach (file($file) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '--')) {
                continue;
            }

            $query .= ' ' . $line;
            if (!str_ends_with($line, ';')) {
                continue;
            }

            $query = str_replace(self::DEFAULT_PREFIX, $this->getPrefix(), trim($query));
            if (preg_match('/^DROP TABLE/i', $query) !== 1) {
                $query = rtrim($query, ';');
                if ($isMySQL && preg_match('/^CREATE TABLE /i', $query) === 1) {
                    $query .= ' DEFAULT CHARACTER SET utf8';
                }

                $queries[] = $query;
            }

            $query = '';
        }

        return $queries;
    }
}
