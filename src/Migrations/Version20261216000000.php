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
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Override;

/**
 * The SQLite schema of Phyxo 5.0.0 lacks the uuid column of the feeds (UserFeed::$uuid), which the MySQL and
 * PostgreSQL schemas have: add it, with a random UUID (version 4) for each existing feed, and its unique index.
 *
 * SQLite only. Index names are unique in a whole SQLite database: the index carries the table prefix.
 */
final class Version20261216000000 extends AbstractPhyxoMigration
{
    /**
     * A random UUID, version 4, in SQL of SQLite.
     */
    private const string RANDOM_UUID = "lower(hex(randomblob(4)) || '-' || hex(randomblob(2)) || '-4' || substr(hex(randomblob(2)), 2) || '-'"
        . " || substr('89ab', 1 + (abs(random()) % 4), 1) || substr(hex(randomblob(2)), 2) || '-' || hex(randomblob(6)))";

    #[Override]
    public function getDescription(): string
    {
        return 'Add the uuid column of the feeds to the SQLite schema';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        if (!$this->platform instanceof SQLitePlatform || !$schema->hasTable($this->table('user_feed'))
            || $schema->getTable($this->table('user_feed'))->hasColumn('uuid')) {
            return;
        }

        $this->addSql(sprintf("ALTER TABLE %s ADD COLUMN uuid VARCHAR(36) DEFAULT '' NOT NULL", $this->table('user_feed')));
        $this->addSql(sprintf('UPDATE %s SET uuid = %s', $this->table('user_feed'), self::RANDOM_UUID));
        $this->addSql(sprintf('CREATE UNIQUE INDEX %s ON %s (uuid)', $this->table('uniq_user_feed_uuid'), $this->table('user_feed')));
    }

    #[Override]
    public function down(Schema $schema): void
    {
        if (!$this->platform instanceof SQLitePlatform) {
            return;
        }

        $this->addSql(sprintf('DROP INDEX IF EXISTS %s', $this->table('uniq_user_feed_uuid')));
        $this->addSql(sprintf('ALTER TABLE %s DROP COLUMN uuid', $this->table('user_feed')));
    }
}
