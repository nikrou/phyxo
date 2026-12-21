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
 * The configuration keys of the tag permissions take the names of their labels on the admin page (TagPermissionEnum).
 * The admin page and the code that applies the permissions used different keys, so tag moderation never applied.
 * The checkboxes "Moderate added tags" and "Moderate deleted tags" were stored in tags_publish_immediately and
 * tags_delete_immediately: their values already mean "moderate" and are kept as they are.
 * The admin page stored "Only add existing tags" in tags_existing_only: that value wins over tags_existing_tags_only.
 */
final class Version20261221164554 extends AbstractPhyxoMigration
{
    private const array RENAMED_KEYS = [
        'tags_permission_add' => 'tags_who_can_add',
        'tags_permission_delete' => 'tags_who_can_delete',
        'tags_existing_tags_only' => 'tags_add_existing_only',
        'tags_publish_immediately' => 'tags_moderate_added',
        'tags_delete_immediately' => 'tags_moderate_deleted',
    ];

    #[Override]
    public function getDescription(): string
    {
        return 'Rename the configuration keys of the tag permissions after their labels';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $config = $this->table('config');
        if ($this->connection->fetchOne(sprintf('SELECT COUNT(*) FROM %s WHERE param = ?', $config), ['tags_existing_only']) > 0) {
            $this->addSql(sprintf('DELETE FROM %s WHERE param = ?', $config), ['tags_existing_tags_only']);
            $this->addSql(sprintf('UPDATE %s SET param = ? WHERE param = ?', $config), ['tags_existing_tags_only', 'tags_existing_only']);
        }

        foreach (self::RENAMED_KEYS as $old => $new) {
            $this->addSql(sprintf('UPDATE %s SET param = ? WHERE param = ?', $config), [$new, $old]);
        }
    }

    #[Override]
    public function down(Schema $schema): void
    {
        foreach (self::RENAMED_KEYS as $old => $new) {
            $this->addSql(sprintf('UPDATE %s SET param = ? WHERE param = ?', $this->table('config')), [$old, $new]);
        }
    }
}
