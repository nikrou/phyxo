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
use Doctrine\DBAL\Schema\Schema;
use Override;

/**
 * Before 4.0, publish_tags_immediately and delete_tags_immediately held the moderation of tags: false meant moderated,
 * and it was the default value. Version 4.0 stopped creating these keys but the code went on reading them.
 * A gallery whose tag permissions were saved since has tags_moderate_added and tags_moderate_deleted: they are kept.
 */
final class Version20261224104804 extends AbstractPhyxoMigration
{
    private const array REPLACED_KEYS = [
        'publish_tags_immediately' => 'tags_moderate_added',
        'delete_tags_immediately' => 'tags_moderate_deleted',
    ];

    private const array REMOVED_KEYS = ['publish_tags_immediately', 'delete_tags_immediately', 'show_pending_added_tags', 'show_pending_deleted_tags'];

    #[Override]
    public function getDescription(): string
    {
        return 'Keep the moderation of tags of the installations made before 4.0';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $config = $this->table('config');
        foreach (self::REPLACED_KEYS as $old => $new) {
            $this->addSql(
                sprintf(
                    "INSERT INTO %1\$s (param, value, type) SELECT '%2\$s', CASE WHEN old.type = 'boolean' AND old.value <> 'true' THEN 'true' WHEN old.type <> 'boolean' AND old.value = '0' THEN 'true' ELSE 'false' END, 'boolean' FROM %1\$s old WHERE old.param = '%3\$s' AND NOT EXISTS (SELECT 1 FROM %1\$s saved WHERE saved.param = '%2\$s')",
                    $config,
                    $new,
                    $old,
                )
            );
        }

        foreach (self::REMOVED_KEYS as $key) {
            $this->addSql(sprintf('DELETE FROM %s WHERE param = ?', $config), [$key]);
        }
    }

    #[Override]
    public function down(Schema $schema): void
    {
        // nothing to restore: the previous versions read the keys that replace the old ones
    }
}
