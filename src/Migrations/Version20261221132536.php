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
 * user_cache.nb_available_tags and user_cache.nb_available_comments become caches of the numbers of tags and of comments
 * a user can see, NULL until they are counted. Before, they were reset to 0 and never written: 0 would now be read as "none".
 */
final class Version20261221132536 extends AbstractPhyxoMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Forget the numbers of available tags and comments stored in the user cache, so that they are counted again';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $this->addSql(sprintf('UPDATE %s SET nb_available_tags = NULL, nb_available_comments = NULL', $this->table('user_cache')));
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $this->addSql(sprintf('UPDATE %s SET nb_available_tags = 0, nb_available_comments = 0', $this->table('user_cache')));
    }
}
