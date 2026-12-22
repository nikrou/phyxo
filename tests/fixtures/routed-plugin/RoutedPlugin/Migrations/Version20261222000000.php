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

namespace Plugins\RoutedPlugin\Migrations;

use App\Doctrine\Migrations\AbstractPhyxoMigration;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Override;

final class Version20261222000000 extends AbstractPhyxoMigration
{
    #[Override]
    public function up(Schema $schema): void
    {
        $table = Table::editor()
            ->setUnquotedName($this->table('routed_plugin_places'))
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('name')->setTypeName(Types::STRING)->setLength(100)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->create();

        foreach ($this->platform->getCreateTableSQL($table) as $query) {
            $this->addSql($query);
        }
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $this->addSql($this->platform->getDropTableSQL($this->table('routed_plugin_places')));
    }
}
