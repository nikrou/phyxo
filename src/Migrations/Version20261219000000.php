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
 * The translation files of the languages shipped with Phyxo 5.0 have no header: its installer recorded their code as
 * name ("en_GB") and "0" as version, and users choose their language among those names. Give them the name and the
 * version of the header of their files.
 *
 * Only the rows the installer of 5.0 wrote (name equal to the code) are changed.
 */
final class Version20261219000000 extends AbstractPhyxoMigration
{
    private const string VERSION = '6.0.0';

    private const array NAMES = [
        'en_GB' => 'English [GB]',
        'fr_FR' => 'Français [FR]',
    ];

    #[Override]
    public function getDescription(): string
    {
        return 'Name the languages shipped with Phyxo';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        foreach (self::NAMES as $id => $name) {
            $this->addSql(
                sprintf('UPDATE %s SET name = ?, version = ? WHERE id = ? AND name = ?', $this->table('languages')),
                [$name, self::VERSION, $id, $id]
            );
        }
    }

    #[Override]
    public function down(Schema $schema): void
    {
        foreach (self::NAMES as $id => $name) {
            $this->addSql(
                sprintf("UPDATE %s SET name = ?, version = '0' WHERE id = ? AND name = ?", $this->table('languages')),
                [$id, $id, $name]
            );
        }
    }
}
