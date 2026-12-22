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

use Doctrine\DBAL\Connection;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\Version;
use Psr\Log\LoggerInterface;

/**
 * Applies the migrations of a plugin (Plugins\<id>\Migrations, extending AbstractPhyxoMigration), and reverts them when
 * the plugin is uninstalled.
 *
 * They are recorded in their own table: doctrine:migrations:migrate would report them as unknown in the table of the
 * migrations of Phyxo.
 */
class PluginMigrator
{
    final public const string VERSIONS_TABLE = 'plugin_migration_versions';
    private const string BEFORE_FIRST_MIGRATION = '0';

    public function __construct(
        private readonly Connection $connection,
        private readonly string $prefix,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function migrate(string $pluginId, string $pluginDir): void
    {
        $dependencyFactory = $this->createDependencyFactory($pluginId, $pluginDir);
        if ($dependencyFactory !== null) {
            $this->migrateTo($dependencyFactory, $dependencyFactory->getVersionAliasResolver()->resolveVersionAlias('latest'));
        }
    }

    public function revert(string $pluginId, string $pluginDir): void
    {
        $dependencyFactory = $this->createDependencyFactory($pluginId, $pluginDir);
        if ($dependencyFactory !== null) {
            $this->migrateTo($dependencyFactory, new Version(self::BEFORE_FIRST_MIGRATION));
        }
    }

    private function migrateTo(DependencyFactory $dependencyFactory, Version $version): void
    {
        $plan = $dependencyFactory->getMigrationPlanCalculator()->getPlanUntilVersion($version);
        if (count($plan) > 0) {
            $dependencyFactory->getMigrator()->migrate($plan, new MigratorConfiguration());
        }
    }

    private function createDependencyFactory(string $pluginId, string $pluginDir): ?DependencyFactory
    {
        $migrationsDir = $pluginDir . '/Migrations';
        if (glob($migrationsDir . '/*.php') === [] || !is_dir($migrationsDir)) {
            return null;
        }

        $dependencyFactory = PrefixedDependencyFactory::create($this->connection, $this->prefix, $this->logger, sprintf('Plugins\%s\Migrations', $pluginId), $migrationsDir, self::VERSIONS_TABLE);
        $dependencyFactory->getMetadataStorage()->ensureInitialized();

        return $dependencyFactory;
    }
}
