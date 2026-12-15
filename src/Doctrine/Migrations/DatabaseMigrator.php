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

use App\Migrations\Version20261215000000;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\Migrations\Configuration\Configuration;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\ExistingConfiguration;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Metadata\Storage\TableMetadataStorageConfiguration;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\DbalMigrationFactory;
use Doctrine\Migrations\Version\Direction;
use Doctrine\Migrations\Version\ExecutionResult;
use Doctrine\Migrations\Version\MigrationFactory;
use Doctrine\Migrations\Version\Version;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Brings the database schema up to date, for a new installation as well as for an upgrade.
 *
 * Works on any connection, so that the installer can use it before the configuration (.env.local) exists.
 */
class DatabaseMigrator
{
    /**
     * Schema of Phyxo 5.0.0, the oldest release that can be upgraded.
     */
    final public const string BASELINE = Version20261215000000::class;

    private readonly LoggerInterface $logger;

    public function __construct(
        private readonly Connection $connection,
        private readonly string $prefix,
        private readonly string $rootProjectDir,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * Applies the migrations not applied yet.
     *
     * @return list<string> the migrations applied
     */
    public function migrate(): array
    {
        $dependencyFactory = $this->createDependencyFactory();

        $metadataStorage = $dependencyFactory->getMetadataStorage();
        $metadataStorage->ensureInitialized();

        // a Phyxo 5.0 installation, created before migrations were used: its schema is the baseline
        if (count($metadataStorage->getExecutedMigrations()) === 0 && $this->isInstalled()) {
            $metadataStorage->complete(new ExecutionResult(new Version(self::BASELINE), Direction::UP, new DateTimeImmutable()));
        }

        $latest = $dependencyFactory->getVersionAliasResolver()->resolveVersionAlias('latest');
        $plan = $dependencyFactory->getMigrationPlanCalculator()->getPlanUntilVersion($latest);
        if (count($plan) === 0) {
            return [];
        }

        $dependencyFactory->getMigrator()->migrate($plan, new MigratorConfiguration());

        $applied = [];
        foreach ($plan->getItems() as $item) {
            $applied[] = (string) $item->getVersion();
        }

        return $applied;
    }

    /**
     * Migrations configured as in config/packages/doctrine_migrations.yaml, with the table prefix given to them.
     */
    public function createDependencyFactory(): DependencyFactory
    {
        $configuration = new Configuration();
        $configuration->addMigrationsDirectory('App\Migrations', $this->rootProjectDir . '/src/Migrations');
        $storage = new TableMetadataStorageConfiguration();
        $storage->setTableName($this->prefix . 'migration_versions');
        $configuration->setMetadataStorageConfiguration($storage);

        $dependencyFactory = DependencyFactory::fromConnection(new ExistingConfiguration($configuration), new ExistingConnection($this->connection), $this->logger);
        $dependencyFactory->setDefinition(
            MigrationFactory::class,
            fn (): MigrationFactory => new PrefixedMigrationFactory(new DbalMigrationFactory($this->connection, $this->logger), $this->prefix)
        );

        return $dependencyFactory;
    }

    private function isInstalled(): bool
    {
        return $this->connection->createSchemaManager()->tablesExist([$this->prefix . 'config']);
    }
}
