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
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Override;

/**
 * Tag changes waiting for an administrator (App\Entity\TagProposal) leave image_tag, which only keeps the tags images have.
 *
 * image_tag told a pending change by validated = false, with status 1 for an addition and 0 for a deletion.
 */
final class Version20261223170000 extends AbstractPhyxoMigration
{
    private const array REMOVED_KEYS = ['tags_show_pending_added', 'tags_show_pending_deleted'];

    #[Override]
    public function getDescription(): string
    {
        return 'Move the tag changes waiting for validation to their own table';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $table = Table::editor()
            ->setUnquotedName($this->table('tag_proposals'))
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('image_id')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('tag_id')->setTypeName(Types::INTEGER)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('proposed_by')->setTypeName(Types::INTEGER)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('action')->setTypeName(Types::STRING)->setLength(10)->create(),
                Column::editor()->setUnquotedName('new_tag_name')->setTypeName(Types::STRING)->setLength(255)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('created_at')->setTypeName(Types::DATETIME_IMMUTABLE)->setNotNull(false)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName($this->table('idx_tag_proposals_image_id'))->setUnquotedColumnNames('image_id'),
                Index::editor()->setUnquotedName($this->table('idx_tag_proposals_tag_id'))->setUnquotedColumnNames('tag_id'),
                Index::editor()->setUnquotedName($this->table('idx_tag_proposals_proposed_by'))->setUnquotedColumnNames('proposed_by'),
            )
            ->setForeignKeyConstraints(
                $this->foreignKey('image_id', 'images', ReferentialAction::CASCADE),
                $this->foreignKey('tag_id', 'tags', ReferentialAction::CASCADE),
                $this->foreignKey('proposed_by', 'users', ReferentialAction::SET_NULL),
            )
            ->create();

        foreach ($this->platform->getCreateTableSQL($table) as $query) {
            $this->addSql($query);
        }

        $imageTag = $this->table('image_tag');
        $this->addSql(sprintf(
            "INSERT INTO %s (image_id, tag_id, proposed_by, action) SELECT it.image_id, it.tag_id, u.id, CASE WHEN it.status = 0 THEN 'delete' ELSE 'add' END FROM %s it INNER JOIN %s i ON i.id = it.image_id INNER JOIN %s t ON t.id = it.tag_id LEFT JOIN %s u ON u.id = it.created_by WHERE it.validated = false",
            $this->table('tag_proposals'),
            $imageTag,
            $this->table('images'),
            $this->table('tags'),
            $this->table('users'),
        ));
        $this->addSql(sprintf('DELETE FROM %s WHERE (validated = false AND (status IS NULL OR status <> 0)) OR (validated = true AND status = 0)', $imageTag));
        // created_by held who asked for the deletion: who added the tag is lost
        $this->addSql(sprintf('UPDATE %s SET created_by = NULL WHERE validated = false', $imageTag));
        $this->addSql(sprintf('ALTER TABLE %s DROP COLUMN validated', $imageTag));
        $this->addSql(sprintf('ALTER TABLE %s DROP COLUMN status', $imageTag));

        foreach (self::REMOVED_KEYS as $key) {
            $this->addSql(sprintf('DELETE FROM %s WHERE param = ?', $this->table('config')), [$key]);
        }

        $this->forgetCountersOfAvailableTags();
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $imageTag = $this->table('image_tag');
        $proposals = $this->table('tag_proposals');

        $this->addSql(sprintf('ALTER TABLE %s ADD COLUMN validated BOOLEAN DEFAULT true NOT NULL', $imageTag));
        $this->addSql(sprintf('ALTER TABLE %s ADD COLUMN status INTEGER DEFAULT 1', $imageTag));
        $this->addSql(sprintf(
            "UPDATE %1\$s SET validated = false, status = 0, created_by = (SELECT MIN(p.proposed_by) FROM %2\$s p WHERE p.image_id = %1\$s.image_id AND p.tag_id = %1\$s.tag_id AND p.action = 'delete') WHERE EXISTS (SELECT 1 FROM %2\$s p WHERE p.image_id = %1\$s.image_id AND p.tag_id = %1\$s.tag_id AND p.action = 'delete')",
            $imageTag,
            $proposals,
        ));
        // the additions of a tag that does not exist yet are lost: image_tag cannot hold them
        $this->addSql(sprintf(
            "INSERT INTO %1\$s (image_id, tag_id, created_by, validated, status) SELECT p.image_id, p.tag_id, MIN(p.proposed_by), false, 1 FROM %2\$s p LEFT JOIN %1\$s it ON it.image_id = p.image_id AND it.tag_id = p.tag_id WHERE p.action = 'add' AND p.tag_id IS NOT NULL AND it.image_id IS NULL GROUP BY p.image_id, p.tag_id",
            $imageTag,
            $proposals,
        ));
        $this->addSql($this->platform->getDropTableSQL($proposals));

        foreach (self::REMOVED_KEYS as $key) {
            $this->addSql(sprintf('INSERT INTO %s (param, value, type) VALUES (?, ?, ?)', $this->table('config')), [$key, 'false', 'boolean']);
        }

        $this->forgetCountersOfAvailableTags();
    }

    /**
     * @param non-empty-string $column
     * @param non-empty-string $referencedTable
     */
    private function foreignKey(string $column, string $referencedTable, ReferentialAction $onDelete): ForeignKeyConstraint
    {
        return ForeignKeyConstraint::editor()
            ->setUnquotedName($this->table('fk_tag_proposals_' . $column))
            ->setUnquotedReferencingColumnNames($column)
            ->setUnquotedReferencedTableName($this->table($referencedTable))
            ->setUnquotedReferencedColumnNames('id')
            ->setOnDeleteAction($onDelete)
            ->create();
    }

    private function forgetCountersOfAvailableTags(): void
    {
        $this->addSql(sprintf('UPDATE %s SET nb_available_tags = NULL', $this->table('user_cache')));
    }
}
