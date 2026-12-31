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
 * Only the galleries that had these parameters in local/config/config.inc.php have them in database.
 * The others get the behaviour they had without them.
 */
final class Version20261231170000 extends AbstractPhyxoMigration
{
    private const array PARAMETERS = ['authorize_remembering' => 'true', 'never_delete_originals' => 'false'];

    #[Override]
    public function getDescription(): string
    {
        return 'Add the parameters of the automatic login and of the deletion of the original files';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $saved = $this->connection->fetchFirstColumn(sprintf('SELECT param FROM %s', $this->table('config')));
        if ($saved === []) {
            // new installation: install/config.sql holds these parameters
            return;
        }

        foreach (self::PARAMETERS as $param => $value) {
            $this->addSql(
                sprintf("INSERT INTO %1\$s (param, value, type) SELECT '%2\$s', '%3\$s', 'boolean' FROM (SELECT COUNT(*) AS saved FROM %1\$s WHERE param = '%2\$s') existing WHERE existing.saved = 0", $this->table('config'), $param, $value)
            );
        }
    }

    #[Override]
    public function down(Schema $schema): void
    {
        // nothing to restore: the previous versions read these parameters
    }
}
