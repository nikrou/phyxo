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
 * Scopes of the REST API tokens (App\Enum\ApiTokenScope), separated by commas. The existing tokens can only read.
 */
final class Version20261231180000 extends AbstractPhyxoMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Add the scopes of the REST API tokens';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $this->addSql(sprintf("ALTER TABLE %s ADD COLUMN scopes VARCHAR(50) DEFAULT 'read' NOT NULL", $this->table('api_tokens')));
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $this->addSql(sprintf('ALTER TABLE %s DROP COLUMN scopes', $this->table('api_tokens')));
    }
}
