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

namespace App\Doctrine\Migrations;

use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Version\MigrationFactory;
use Override;

/**
 * Gives the table prefix of the installation to Phyxo migrations.
 */
final readonly class PrefixedMigrationFactory implements MigrationFactory
{
    public function __construct(private MigrationFactory $migrationFactory, private string $prefix, private ?string $rootProjectDir = null)
    {
    }

    #[Override]
    public function createVersion(string $migrationClassName): AbstractMigration
    {
        $migration = $this->migrationFactory->createVersion($migrationClassName);
        if ($migration instanceof AbstractPhyxoMigration) {
            $migration->setPrefix($this->prefix);
            if ($this->rootProjectDir !== null) {
                $migration->setRootProjectDir($this->rootProjectDir);
            }
        }

        return $migration;
    }
}
