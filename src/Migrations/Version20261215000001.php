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
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Override;

/**
 * Upgrades are now Doctrine migrations: the table of the upgrades inherited from Piwigo is no longer used.
 */
final class Version20261215000001 extends AbstractPhyxoMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Remove the table of the legacy upgrades';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        if ($schema->hasTable($this->table('upgrade'))) {
            $this->addSql($this->platform->getDropTableSQL($this->table('upgrade')));
        }
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $table = Table::editor()
            ->setUnquotedName($this->table('upgrade'))
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::STRING)->setLength(40)->create(),
                Column::editor()->setUnquotedName('applied')->setTypeName(Types::DATETIME_MUTABLE)->create(),
                Column::editor()->setUnquotedName('description')->setTypeName(Types::STRING)->setLength(255)->setNotNull(false)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->create();

        foreach ($this->platform->getCreateTableSQL($table) as $query) {
            $this->addSql($query);
        }
    }
}
