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
use Symfony\Component\Uid\Uuid;

/**
 * The upgrades of the releases before 5.0 never added the uuid column of the feeds (UserFeed::$uuid): an installation
 * made before 5.0 and upgraded has none, whatever its database, and its notification page fails. Add it where it is
 * missing, with a random UUID (version 4) for each existing feed, and its unique index.
 *
 * The uuid is the secret of the url of a feed: it comes from a random generator, not from the database.
 * Version20261216000000 adds the column to the SQLite schema of 5.0.0, before this one.
 */
final class Version20261219100000 extends AbstractPhyxoMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Add the uuid column of the feeds to installations upgraded from a release before 5.0';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $table = $this->table('user_feed');
        if (!$schema->hasTable($table) || $schema->getTable($table)->hasColumn('uuid')) {
            return;
        }

        $this->addSql(sprintf("ALTER TABLE %s ADD COLUMN uuid VARCHAR(36) DEFAULT '' NOT NULL", $table));
        foreach ($this->connection->fetchFirstColumn(sprintf('SELECT id FROM %s', $table)) as $id) {
            $this->addSql(sprintf('UPDATE %s SET uuid = ? WHERE id = ?', $table), [Uuid::v4()->toRfc4122(), $id]);
        }

        // SQLite cannot change a column: the default stays there, as in Version20261216000000
        if (!$this->platform instanceof SQLitePlatform) {
            $this->addSql(sprintf('ALTER TABLE %s ALTER COLUMN uuid DROP DEFAULT', $table));
        }

        $this->addSql(sprintf('CREATE UNIQUE INDEX %s ON %s (uuid)', $this->table('uniq_user_feed_uuid'), $table));
    }

    #[Override]
    public function down(Schema $schema): void
    {
        // the column of the installations made with 5.0 or later cannot be told from the one added here
        $this->throwIrreversibleMigrationException();
    }
}
