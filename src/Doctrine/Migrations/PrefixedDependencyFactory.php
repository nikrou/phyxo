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
use Doctrine\Migrations\Configuration\Configuration;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\ExistingConfiguration;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Metadata\Storage\TableMetadataStorageConfiguration;
use Doctrine\Migrations\Version\DbalMigrationFactory;
use Doctrine\Migrations\Version\MigrationFactory;
use Psr\Log\LoggerInterface;

final class PrefixedDependencyFactory
{
    /**
     * @param non-empty-string $versionsTable without the table prefix
     */
    public static function create(Connection $connection, string $prefix, LoggerInterface $logger, string $namespace, string $directory, string $versionsTable, ?string $rootProjectDir = null): DependencyFactory
    {
        $configuration = new Configuration();
        $configuration->addMigrationsDirectory($namespace, $directory);
        $storage = new TableMetadataStorageConfiguration();
        $storage->setTableName($prefix . $versionsTable);
        $configuration->setMetadataStorageConfiguration($storage);

        $dependencyFactory = DependencyFactory::fromConnection(new ExistingConfiguration($configuration), new ExistingConnection($connection), $logger);
        $dependencyFactory->setDefinition(
            MigrationFactory::class,
            static fn (): MigrationFactory => new PrefixedMigrationFactory(new DbalMigrationFactory($connection, $logger), $prefix, $rootProjectDir)
        );

        return $dependencyFactory;
    }
}
