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
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Override;

/**
 * Personal tokens of the REST API (App\Entity\ApiToken).
 *
 * Index and foreign key names carry the table prefix: SQLite index names and MySQL foreign key names are unique in
 * the whole database, which several installations can share.
 */
final class Version20261220000000 extends AbstractPhyxoMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Add the table of the REST API tokens';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $table = Table::editor()
            ->setUnquotedName($this->table('api_tokens'))
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('user_id')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('name')->setTypeName(Types::STRING)->setLength(100)->create(),
                Column::editor()->setUnquotedName('token_hash')->setTypeName(Types::STRING)->setLength(64)->create(),
                Column::editor()->setUnquotedName('created_at')->setTypeName(Types::DATETIME_IMMUTABLE)->create(),
                Column::editor()->setUnquotedName('expires_at')->setTypeName(Types::DATETIME_IMMUTABLE)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('last_used_at')->setTypeName(Types::DATETIME_IMMUTABLE)->setNotNull(false)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()
                    ->setUnquotedName($this->table('uniq_api_tokens_token_hash'))
                    ->setType(IndexType::UNIQUE)
                    ->setUnquotedColumnNames('token_hash'),
                Index::editor()
                    ->setUnquotedName($this->table('idx_api_tokens_user_id'))
                    ->setUnquotedColumnNames('user_id'),
            )
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName($this->table('fk_api_tokens_user_id'))
                    ->setUnquotedReferencingColumnNames('user_id')
                    ->setUnquotedReferencedTableName($this->table('users'))
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnDeleteAction(ReferentialAction::CASCADE)
                    ->create(),
            )
            ->create();

        foreach ($this->platform->getCreateTableSQL($table) as $query) {
            $this->addSql($query);
        }
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $this->addSql($this->platform->getDropTableSQL($this->table('api_tokens')));
    }
}
