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
 * The general configuration page saved page_banner and week_starts_on, but no page of the gallery used them.
 */
final class Version20261231160000 extends AbstractPhyxoMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Remove the page banner and the first day of the week from the configuration';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        foreach (['page_banner', 'week_starts_on'] as $param) {
            $this->addSql(sprintf('DELETE FROM %s WHERE param = ?', $this->table('config')), [$param]);
        }
    }

    #[Override]
    public function down(Schema $schema): void
    {
        // nothing to restore: the previous versions do not use the values
    }
}
