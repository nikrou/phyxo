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

namespace App\Tests\Doctrine\Migrations;

use App\Doctrine\Migrations\PluginMigrator;
use App\Entity\Plugin;
use App\Enum\ExtensionStateType;
use App\Repository\PluginRepository;
use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use Doctrine\DBAL\Connection;
use Override;
use Phyxo\Plugin\Plugins;
use Plugins\RoutedPlugin\Migrations\Version20261222000000;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * The migrations of a plugin follow its life cycle. Tables have their own prefix, as in DatabaseMigratorTest.
 */
#[SkipDatabaseRollback]
class PluginMigratorTest extends KernelTestCase
{
    // the first test class resets the database for all of them: without this trait, the classes that follow would not have ConfigurationStory
    use ResetDatabase;

    private const string PLUGINS_DIR = __DIR__ . '/../../fixtures/routed-plugin';
    private const string PLUGIN = 'RoutedPlugin';
    private const string PREFIX = 'plm_';
    private const string PLACES_TABLE = self::PREFIX . 'routed_plugin_places';
    private const string VERSIONS_TABLE = self::PREFIX . PluginMigrator::VERSIONS_TABLE;

    private Connection $connection;

    #[Override]
    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = static::getContainer()->get(Connection::class);
        $this->connection = $connection;
        $this->dropTables();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->dropTables();

        parent::tearDown();
    }

    public function testTheMigrationsAreAppliedByTheInstallationAndRevertedByTheUninstallation(): void
    {
        $plugins = $this->createPlugins();

        $this->assertNull($plugins->performAction('activate', self::PLUGIN));
        $this->assertTrue($this->tableExists(self::PLACES_TABLE));
        $this->assertSame([Version20261222000000::class], $this->getAppliedMigrations());

        $this->connection->insert(self::PLACES_TABLE, ['name' => 'Lake']);
        $this->assertNull($plugins->performAction('deactivate', self::PLUGIN));
        $this->assertNull($plugins->performAction('activate', self::PLUGIN));
        $this->assertSame(1, (int) $this->connection->fetchOne(sprintf('SELECT COUNT(*) FROM %s', self::PLACES_TABLE)));

        $this->assertNull($plugins->performAction('uninstall', self::PLUGIN));
        $this->assertFalse($this->tableExists(self::PLACES_TABLE));
        $this->assertSame([], $this->getAppliedMigrations());

        $this->assertNull($plugins->performAction('activate', self::PLUGIN));
        $this->assertTrue($this->tableExists(self::PLACES_TABLE));
    }

    public function testAnUpdateAppliesTheNewMigrations(): void
    {
        $this->createPlugins(ExtensionStateType::ACTIVE)->update(self::PLUGIN, '0.0.1');

        $this->assertTrue($this->tableExists(self::PLACES_TABLE));
    }

    public function testActivatingAPluginWhoseFilesWereReplacedByHandAppliesTheNewMigrations(): void
    {
        $this->assertNull($this->createPlugins(ExtensionStateType::INACTIVE)->performAction('activate', self::PLUGIN));

        $this->assertTrue($this->tableExists(self::PLACES_TABLE));
    }

    public function testNothingIsCreatedForAPluginWithoutMigration(): void
    {
        $migrator = new PluginMigrator($this->connection, self::PREFIX, new NullLogger());

        $migrator->migrate('Plugin1', __DIR__ . '/../../fixtures/plugins/Plugin1');
        $migrator->revert('Plugin1', __DIR__ . '/../../fixtures/plugins/Plugin1');

        $this->assertFalse($this->tableExists(self::VERSIONS_TABLE));
    }

    private function createPlugins(?ExtensionStateType $state = null): Plugins
    {
        $pluginRepository = $this->createStub(PluginRepository::class);
        $pluginRepository->method('findAllByState')->willReturn(
            $state === null ? [] : [new Plugin()->setId(self::PLUGIN)->setState($state)->setVersion('0.0.1')]
        );

        return new Plugins(
            $pluginRepository,
            pluginsDir: self::PLUGINS_DIR,
            pluginMigrator: new PluginMigrator($this->connection, self::PREFIX, new NullLogger()),
        );
    }

    /**
     * @return list<mixed>
     */
    private function getAppliedMigrations(): array
    {
        return $this->connection->fetchFirstColumn(sprintf('SELECT version FROM %s', self::VERSIONS_TABLE));
    }

    /**
     * @param non-empty-string $table
     */
    private function tableExists(string $table): bool
    {
        return $this->connection->createSchemaManager()->tablesExist([$table]);
    }

    private function dropTables(): void
    {
        foreach ([self::PLACES_TABLE, self::VERSIONS_TABLE] as $table) {
            if ($this->tableExists($table)) {
                $this->connection->executeStatement($this->connection->getDatabasePlatform()->getDropTableSQL($table));
            }
        }
    }
}
