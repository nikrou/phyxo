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

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\Migrations\AbstractMigration;
use LogicException;
use Override;

/**
 * Base of Phyxo migrations: table names depend on the prefix chosen at installation (DATABASE_PREFIX),
 * given by PrefixedMigrationFactory. Write table names with table(), never with a hard-coded prefix.
 */
abstract class AbstractPhyxoMigration extends AbstractMigration
{
    private ?string $prefix = null;
    private ?string $rootProjectDir = null;

    public function setPrefix(string $prefix): void
    {
        $this->prefix = $prefix;
    }

    public function setRootProjectDir(string $rootProjectDir): void
    {
        $this->rootProjectDir = $rootProjectDir;
    }

    protected function getRootProjectDir(): string
    {
        return $this->rootProjectDir ?? throw new LogicException(sprintf('No root directory given to migration "%s": migrations must be created by %s.', static::class, PrefixedMigrationFactory::class));
    }

    /**
     * Name of a table with the prefix of the installation: table('images') gives "phyxo_images".
     *
     * @param non-empty-string $name
     *
     * @return non-empty-string
     */
    protected function table(string $name): string
    {
        return $this->getPrefix() . $name;
    }

    protected function getPrefix(): string
    {
        if ($this->prefix === null) {
            throw new LogicException(sprintf('No table prefix given to migration "%s": migrations must be created by %s.', static::class, PrefixedMigrationFactory::class));
        }

        return $this->prefix;
    }

    /**
     * MySQL commits implicitly after each schema change: a transaction around a migration would be meaningless there.
     */
    #[Override]
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }
}
