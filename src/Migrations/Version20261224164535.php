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
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Schema;
use Override;

/**
 * The PostgreSQL and SQLite schemas of 5.0.0 have no index on the tag of image_tag, only the primary key (image_id, tag_id):
 * finding the images of a tag reads the whole table. The MySQL schema has one.
 */
final class Version20261224164535 extends AbstractPhyxoMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Add an index on the tags of the images where it is missing';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        if ($this->hasIndexStartingWithTag($schema)) {
            return;
        }

        $index = Index::editor()->setUnquotedName($this->indexName())->setUnquotedColumnNames('tag_id')->create();
        $this->addSql($this->platform->getCreateIndexSQL($index, $this->table('image_tag')));
    }

    #[Override]
    public function down(Schema $schema): void
    {
        if ($schema->getTable($this->table('image_tag'))->hasIndex($this->indexName())) {
            $this->addSql($this->platform->getDropIndexSQL($this->indexName(), $this->table('image_tag')));
        }
    }

    /**
     * @return non-empty-string
     */
    private function indexName(): string
    {
        return $this->table('idx_image_tag_tag_id');
    }

    private function hasIndexStartingWithTag(Schema $schema): bool
    {
        return array_any(
            $schema->getTable($this->table('image_tag'))->getIndexes(),
            static fn (Index $index): bool => strtolower($index->getIndexedColumns()[0]->getColumnName()->getIdentifier()->getValue()) === 'tag_id'
        );
    }
}
