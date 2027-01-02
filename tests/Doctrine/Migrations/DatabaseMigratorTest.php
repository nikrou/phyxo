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

use App\Doctrine\Migrations\DatabaseMigrator;
use App\Migrations\Version20261215000001;
use App\Migrations\Version20261215000002;
use App\Migrations\Version20261216000000;
use App\Migrations\Version20261219000000;
use App\Migrations\Version20261219100000;
use App\Migrations\Version20261220000000;
use App\Migrations\Version20261221132536;
use App\Migrations\Version20261221164554;
use App\Migrations\Version20261223170000;
use App\Migrations\Version20261224104804;
use App\Migrations\Version20261224164535;
use App\Migrations\Version20261230120000;
use App\Migrations\Version20261230160000;
use App\Migrations\Version20261231160000;
use App\Migrations\Version20261231170000;
use App\Migrations\Version20261231180000;
use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\Direction;
use Doctrine\Migrations\Version\Version;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Phyxo\Image\WatermarkParams;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Migrations create the schema of a new installation and upgrade an existing one, whatever the table prefix.
 *
 * Tables are created in the test database with their own prefixes, apart from the tables of the other tests.
 * Out of the transaction of DAMA: on MySQL, a CREATE or DROP TABLE commits it.
 */
#[SkipDatabaseRollback]
#[Group('migrations')]
class DatabaseMigratorTest extends KernelTestCase
{
    // the first test class resets the database for all of them: without this trait, the classes that follow would not have ConfigurationStory
    use ResetDatabase;

    private const string NEW_INSTALL = 'mig_';
    private const string OLD_INSTALL = 'old_';
    private const string DROP_UPGRADE_TABLE = Version20261215000001::class;
    private const string PREFIX_FOREIGN_KEYS = Version20261215000002::class;
    private const string SQLITE_FEED_UUID = Version20261216000000::class;
    private const string NAME_SHIPPED_LANGUAGES = Version20261219000000::class;
    private const string FEED_UUID = Version20261219100000::class;
    private const string API_TOKENS = Version20261220000000::class;
    private const string FORGET_MENU_COUNTERS = Version20261221132536::class;
    private const string RENAME_TAG_PERMISSION_KEYS = Version20261221164554::class;
    private const string TAG_PROPOSALS = Version20261223170000::class;
    private const string OLD_TAG_MODERATION_KEYS = Version20261224104804::class;
    private const string IMAGE_TAG_INDEX = Version20261224164535::class;
    private const string CONFIGURATION_FILES = Version20261230120000::class;
    private const string WATERMARKS_IN_UPLOAD = Version20261230160000::class;
    private const string UNUSED_PARAMETERS = Version20261231160000::class;
    private const string LOGIN_AND_DELETION_PARAMETERS = Version20261231170000::class;
    private const string API_TOKEN_SCOPES = Version20261231180000::class;

    private Connection $connection;
    private string $rootProjectDir;
    private string $installationDir;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = static::getContainer()->get(Connection::class);
        $this->connection = $connection;
        $rootProjectDir = static::getContainer()->getParameter('root_project_dir');
        $this->assertIsString($rootProjectDir);
        $this->rootProjectDir = $rootProjectDir;
        // not the directory of the developer: the migrations read its configuration file and copy its watermarks
        $this->installationDir = sys_get_temp_dir() . '/phyxo-installation-' . bin2hex(random_bytes(6));
        new Filesystem()->symlink($rootProjectDir . '/src/Migrations', $this->installationDir . '/src/Migrations');

        $this->dropTables(self::NEW_INSTALL);
        $this->dropTables(self::OLD_INSTALL);
    }

    protected function tearDown(): void
    {
        $this->dropTables(self::NEW_INSTALL);
        $this->dropTables(self::OLD_INSTALL);
        new Filesystem()->remove($this->installationDir);

        parent::tearDown();
    }

    public function testNewInstallation(): void
    {
        $applied = $this->createMigrator(self::NEW_INSTALL)->migrate();

        $this->assertSame([DatabaseMigrator::BASELINE, self::DROP_UPGRADE_TABLE, self::PREFIX_FOREIGN_KEYS, self::SQLITE_FEED_UUID, self::NAME_SHIPPED_LANGUAGES, self::FEED_UUID, self::API_TOKENS, self::FORGET_MENU_COUNTERS, self::RENAME_TAG_PERMISSION_KEYS, self::TAG_PROPOSALS, self::OLD_TAG_MODERATION_KEYS, self::IMAGE_TAG_INDEX, self::CONFIGURATION_FILES, self::WATERMARKS_IN_UPLOAD, self::UNUSED_PARAMETERS, self::LOGIN_AND_DELETION_PARAMETERS, self::API_TOKEN_SCOPES], $applied);
        $tables = $this->getTableNames(self::NEW_INSTALL);
        $this->assertContains('config', $tables);
        $this->assertContains('images', $tables);
        $this->assertContains('migration_versions', $tables);
        $this->assertNotContains('upgrade', $tables);

        // names of foreign keys are unique in a whole MySQL database: they carry the prefix of the installation
        // (the SQLite schema has foreign keys without names, the PostgreSQL one has none)
        if ($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            foreach (array_keys($this->getForeignKeys(self::NEW_INSTALL)) as $name) {
                $this->assertStringStartsWith(self::NEW_INSTALL . 'fk_', $name);
            }
        }

        // nothing left to apply
        $this->assertSame([], $this->createMigrator(self::NEW_INSTALL)->migrate());
    }

    public function testSchemaMatchesEntities(): void
    {
        $this->createMigrator(self::NEW_INSTALL)->migrate();

        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entitiesSchema = new SchemaTool($entityManager)->getSchemaFromMetadata($entityManager->getMetadataFactory()->getAllMetadata());

        // the entities of the test kernel use the "phyxo_" prefix
        $expected = [];
        foreach ($entitiesSchema->getTables() as $table) {
            $expected[$this->unprefix($this->getName($table), 'phyxo_')] = $this->getColumnNames($table->getColumns());
        }

        ksort($expected);

        $migrated = [];
        $schemaManager = $this->connection->createSchemaManager();
        foreach ($this->getTableNames(self::NEW_INSTALL) as $name) {
            if ($name !== 'migration_versions') {
                $migrated[$name] = $this->getColumnNames($schemaManager->introspectTableColumnsByUnquotedName(self::NEW_INSTALL . $name));
            }
        }

        ksort($migrated);

        $this->assertSame($expected, $migrated, 'The migrations must create the tables and columns of the entities.');
    }

    public function testExistingInstallationOfPhyxo50(): void
    {
        // an installation of Phyxo 5.0: the baseline schema, but no migration recorded
        $this->installBaseline(self::OLD_INSTALL);
        $this->connection->executeStatement($this->connection->getDatabasePlatform()->getDropTableSQL(self::OLD_INSTALL . 'migration_versions'));
        $this->connection->insert(self::OLD_INSTALL . 'config', ['param' => 'gallery_title', 'type' => 'string', 'value' => 'My gallery']);

        $applied = $this->createMigrator(self::OLD_INSTALL)->migrate();

        // the baseline is recognized, not run again: its tables already exist
        $this->assertSame([self::DROP_UPGRADE_TABLE, self::PREFIX_FOREIGN_KEYS, self::SQLITE_FEED_UUID, self::NAME_SHIPPED_LANGUAGES, self::FEED_UUID, self::API_TOKENS, self::FORGET_MENU_COUNTERS, self::RENAME_TAG_PERMISSION_KEYS, self::TAG_PROPOSALS, self::OLD_TAG_MODERATION_KEYS, self::IMAGE_TAG_INDEX, self::CONFIGURATION_FILES, self::WATERMARKS_IN_UPLOAD, self::UNUSED_PARAMETERS, self::LOGIN_AND_DELETION_PARAMETERS, self::API_TOKEN_SCOPES], $applied);
        $executed = $this->createMigrator(self::OLD_INSTALL)->createDependencyFactory()->getMetadataStorage()->getExecutedMigrations();
        $this->assertTrue($executed->hasMigration(new Version(DatabaseMigrator::BASELINE)));
        $this->assertNotContains('upgrade', $this->getTableNames(self::OLD_INSTALL));

        // data are kept
        $this->assertSame('My gallery', $this->connection->fetchOne(sprintf('SELECT value FROM %sconfig WHERE param = ?', self::OLD_INSTALL), ['gallery_title']));
    }

    public function testLanguagesShippedWithPhyxo50AreNamed(): void
    {
        // the installer of Phyxo 5.0 recorded the code of its languages as their name; another language has its own
        $this->installBaseline(self::OLD_INSTALL);
        $this->connection->executeStatement($this->connection->getDatabasePlatform()->getDropTableSQL(self::OLD_INSTALL . 'migration_versions'));
        $this->connection->insert(self::OLD_INSTALL . 'languages', ['id' => 'en_GB', 'name' => 'en_GB', 'version' => '0']);
        $this->connection->insert(self::OLD_INSTALL . 'languages', ['id' => 'fr_FR', 'name' => 'Mon français', 'version' => '1.0.0']);
        $this->connection->insert(self::OLD_INSTALL . 'languages', ['id' => 'de_DE', 'name' => 'Deutsch [DE]', 'version' => '5.0.0']);

        $this->createMigrator(self::OLD_INSTALL)->migrate();

        $languages = $this->connection->fetchAllAssociativeIndexed(sprintf('SELECT id, name, version FROM %slanguages ORDER BY id', self::OLD_INSTALL));
        $this->assertSame([
            'de_DE' => ['name' => 'Deutsch [DE]', 'version' => '5.0.0'],
            'en_GB' => ['name' => 'English [GB]', 'version' => '6.0.0'],
            'fr_FR' => ['name' => 'Mon français', 'version' => '1.0.0'],
        ], $languages);
    }

    public function testSqliteFeedsGetAUuid(): void
    {
        if (!$this->connection->getDatabasePlatform() instanceof SQLitePlatform) {
            $this->markTestSkipped('Only the SQLite schema of Phyxo 5.0 lacks the uuid of the feeds.');
        }

        // an installation of Phyxo 5.0 on SQLite, with feeds
        $this->installBaseline(self::OLD_INSTALL);
        $this->connection->executeStatement($this->connection->getDatabasePlatform()->getDropTableSQL(self::OLD_INSTALL . 'migration_versions'));
        $this->connection->insert(self::OLD_INSTALL . 'user_feed', ['id' => 'feed1', 'user_id' => 1]);
        $this->connection->insert(self::OLD_INSTALL . 'user_feed', ['id' => 'feed2', 'user_id' => 2]);

        $this->createMigrator(self::OLD_INSTALL)->migrate();

        $uuids = $this->connection->fetchFirstColumn(sprintf('SELECT uuid FROM %suser_feed ORDER BY id', self::OLD_INSTALL));
        $this->assertCount(2, $uuids);
        foreach ($uuids as $uuid) {
            $this->assertIsString($uuid);
            $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $uuid);
        }

        $this->assertNotSame($uuids[0], $uuids[1]);

        // the uuid is unique
        $this->expectException(UniqueConstraintViolationException::class);
        $this->connection->insert(self::OLD_INSTALL . 'user_feed', ['id' => 'feed3', 'user_id' => 3, 'uuid' => $uuids[0]]);
    }

    public function testFeedsOfAnInstallationUpgradedFromBefore50GetAUuid(): void
    {
        // an installation made before 5.0 and upgraded to it: its feeds have no uuid, whatever the database
        $this->installBaseline(self::OLD_INSTALL);
        $this->connection->executeStatement($this->connection->getDatabasePlatform()->getDropTableSQL(self::OLD_INSTALL . 'migration_versions'));
        $feeds = self::OLD_INSTALL . 'user_feed';
        if (!$this->connection->getDatabasePlatform() instanceof SQLitePlatform) {
            $this->connection->executeStatement(sprintf('ALTER TABLE %s DROP COLUMN uuid', $feeds));
        }

        foreach ([1 => 'john', 2 => 'jane', 3 => 'jim'] as $id => $username) {
            $this->connection->insert(self::OLD_INSTALL . 'users', ['id' => $id, 'username' => $username]);
        }

        $this->connection->insert($feeds, ['id' => 1, 'user_id' => 1]);
        $this->connection->insert($feeds, ['id' => 2, 'user_id' => 2]);

        $this->createMigrator(self::OLD_INSTALL)->migrate();

        $uuids = $this->connection->fetchFirstColumn(sprintf('SELECT uuid FROM %s ORDER BY id', $feeds));
        $this->assertCount(2, $uuids);
        foreach ($uuids as $uuid) {
            $this->assertIsString($uuid);
            $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $uuid);
        }

        $this->assertNotSame($uuids[0], $uuids[1]);

        // the uuid is unique
        $this->expectException(UniqueConstraintViolationException::class);
        $this->connection->insert($feeds, ['id' => 3, 'user_id' => 3, 'uuid' => $uuids[0]]);
    }

    public function testTheStoredNumbersOfAvailableTagsAndCommentsAreForgotten(): void
    {
        // an installation of Phyxo 5.0, whose user cache holds 0, the value it used to reset these columns to
        $this->installBaseline(self::OLD_INSTALL);
        $this->connection->executeStatement($this->connection->getDatabasePlatform()->getDropTableSQL(self::OLD_INSTALL . 'migration_versions'));
        $this->connection->insert(self::OLD_INSTALL . 'users', ['id' => 1, 'username' => 'john']);
        $this->connection->insert(self::OLD_INSTALL . 'user_cache', ['user_id' => 1, 'cache_update_time' => 0, 'nb_available_tags' => 0, 'nb_available_comments' => 0]);

        $this->createMigrator(self::OLD_INSTALL)->migrate();

        $row = $this->connection->fetchAssociative(sprintf('SELECT nb_available_tags, nb_available_comments FROM %suser_cache WHERE user_id = 1', self::OLD_INSTALL));
        $this->assertIsArray($row);
        $this->assertNull($row['nb_available_tags']);
        $this->assertNull($row['nb_available_comments']);
    }

    public function testTheKeysOfTheTagPermissionsAreRenamed(): void
    {
        // an installation of Phyxo 5.0 whose administrator saved the tag permissions page once
        $this->installBaseline(self::OLD_INSTALL);
        $this->connection->executeStatement($this->connection->getDatabasePlatform()->getDropTableSQL(self::OLD_INSTALL . 'migration_versions'));
        $config = [
            'tags_permission_add' => 'normal',
            'tags_permission_delete' => '',
            'tags_existing_tags_only' => 'false',
            'tags_existing_only' => 'true',
            'tags_publish_immediately' => 'true',
            'tags_delete_immediately' => 'false',
            'tags_show_pending_added' => 'true',
        ];
        foreach ($config as $param => $value) {
            $this->connection->insert(self::OLD_INSTALL . 'config', ['param' => $param, 'value' => $value, 'type' => $value === 'true' || $value === 'false' ? 'boolean' : 'string']);
        }

        $this->createMigrator(self::OLD_INSTALL)->migrate();

        $this->assertSame(
            [
                'tags_add_existing_only' => 'true',
                'tags_moderate_added' => 'true',
                'tags_moderate_deleted' => 'false',
                'tags_who_can_add' => 'normal',
                'tags_who_can_delete' => '',
            ],
            $this->connection->fetchAllKeyValue(sprintf("SELECT param, value FROM %sconfig WHERE param LIKE 'tags!_%%' ESCAPE '!' AND param <> 'tags_default_display_mode' ORDER BY param", self::OLD_INSTALL))
        );
    }

    /**
     * @param array<string, array{?string, string}> $config   value and type of each parameter
     * @param array<string, string>                 $expected
     */
    #[DataProvider('oldTagModeration')]
    public function testTheTagModerationOfInstallationsMadeBefore40IsKept(array $config, array $expected): void
    {
        $this->installBaseline(self::OLD_INSTALL);
        $this->connection->executeStatement($this->connection->getDatabasePlatform()->getDropTableSQL(self::OLD_INSTALL . 'migration_versions'));
        foreach ($config as $param => [$value, $type]) {
            $this->connection->insert(self::OLD_INSTALL . 'config', ['param' => $param, 'value' => $value, 'type' => $type]);
        }

        $this->createMigrator(self::OLD_INSTALL)->migrate();

        $this->assertSame(
            $expected,
            $this->connection->fetchAllKeyValue(sprintf("SELECT param, value FROM %sconfig WHERE param LIKE '%%tags%%' AND param <> 'tags_default_display_mode' ORDER BY param", self::OLD_INSTALL))
        );
        $this->assertSame(
            $expected === [] ? [] : ['boolean'],
            $this->connection->fetchFirstColumn(sprintf("SELECT DISTINCT type FROM %sconfig WHERE param LIKE '%%tags%%' AND param <> 'tags_default_display_mode'", self::OLD_INSTALL))
        );
    }

    /**
     * @return iterable<string, array{array<string, array{?string, string}>, array<string, string>}>
     */
    public static function oldTagModeration(): iterable
    {
        yield 'default of Phyxo 3.0' => [
            ['publish_tags_immediately' => ['false', 'boolean'], 'delete_tags_immediately' => ['false', 'boolean'], 'show_pending_added_tags' => ['false', 'boolean'], 'show_pending_deleted_tags' => ['false', 'boolean']],
            ['tags_moderate_added' => 'true', 'tags_moderate_deleted' => 'true'],
        ];
        yield 'default of Phyxo 2.0' => [
            ['publish_tags_immediately' => ['0', 'string'], 'delete_tags_immediately' => ['0', 'string']],
            ['tags_moderate_added' => 'true', 'tags_moderate_deleted' => 'true'],
        ];
        yield 'only deletions are moderated' => [
            ['publish_tags_immediately' => ['1', 'string'], 'delete_tags_immediately' => ['0', 'string']],
            ['tags_moderate_added' => 'false', 'tags_moderate_deleted' => 'true'],
        ];
        yield 'not moderated' => [
            ['publish_tags_immediately' => ['true', 'boolean'], 'delete_tags_immediately' => [null, 'boolean']],
            ['tags_moderate_added' => 'false', 'tags_moderate_deleted' => 'false'],
        ];
        yield 'permissions saved since with Phyxo 5.0' => [
            ['publish_tags_immediately' => ['false', 'boolean'], 'delete_tags_immediately' => ['true', 'boolean'], 'tags_publish_immediately' => ['false', 'boolean'], 'tags_delete_immediately' => ['true', 'boolean']],
            ['tags_moderate_added' => 'false', 'tags_moderate_deleted' => 'true'],
        ];
        yield 'none of the parameters' => [[], []];
    }

    public function testTheTagChangesWaitingForValidationAreMoved(): void
    {
        $this->installBaseline(self::OLD_INSTALL);
        $this->connection->executeStatement($this->connection->getDatabasePlatform()->getDropTableSQL(self::OLD_INSTALL . 'migration_versions'));
        $this->connection->insert(self::OLD_INSTALL . 'users', ['id' => 1, 'username' => 'john']);
        $this->connection->insert(self::OLD_INSTALL . 'images', ['id' => 1, 'file' => 'peak.jpg', 'path' => './upload/peak.jpg', 'date_available' => '2026-01-01 10:00:00', 'added_by' => 1]);
        $rows = [
            1 => ['validated' => true, 'status' => 1],
            2 => ['validated' => false, 'status' => 1],
            3 => ['validated' => false, 'status' => 0],
            4 => ['validated' => true, 'status' => 0],
        ];
        foreach ($rows as $tagId => $row) {
            $this->connection->insert(self::OLD_INSTALL . 'tags', ['id' => $tagId, 'name' => 'tag ' . $tagId, 'url_name' => 'tag_' . $tagId]);
            $this->connection->insert(self::OLD_INSTALL . 'image_tag', ['image_id' => 1, 'tag_id' => $tagId, 'created_by' => 1, ...$row], ['validated' => Types::BOOLEAN]);
        }

        $migrator = $this->createMigrator(self::OLD_INSTALL);
        $migrator->migrate();

        $this->assertEquals([1 => 1, 3 => null], $this->connection->fetchAllKeyValue(sprintf('SELECT tag_id, created_by FROM %simage_tag ORDER BY tag_id', self::OLD_INSTALL)));
        $this->assertEquals(
            [2 => ['action' => 'add', 'proposed_by' => 1], 3 => ['action' => 'delete', 'proposed_by' => 1]],
            $this->connection->fetchAllAssociativeIndexed(sprintf('SELECT tag_id, action, proposed_by FROM %stag_proposals ORDER BY tag_id', self::OLD_INSTALL))
        );

        $dependencyFactory = $migrator->createDependencyFactory();
        $plan = $dependencyFactory->getMigrationPlanCalculator()->getPlanForVersions([new Version(self::TAG_PROPOSALS)], Direction::DOWN);
        $dependencyFactory->getMigrator()->migrate($plan, new MigratorConfiguration());

        $restored = $this->connection->fetchAllAssociativeIndexed(sprintf('SELECT tag_id, validated, status, created_by FROM %simage_tag ORDER BY tag_id', self::OLD_INSTALL));
        $this->assertSame([1, 2, 3], array_keys($restored));
        $this->assertSame([true, false, false], array_map(static fn (array $row): bool => (bool) $row['validated'], array_values($restored)));
        $this->assertEquals([1, 1, 0], array_column($restored, 'status'));
        $this->assertEquals([1, 1, 1], array_column($restored, 'created_by'));
        $this->assertNotContains('tag_proposals', $this->getTableNames(self::OLD_INSTALL));
    }

    public function testTheTagsOfImagesHaveOneIndex(): void
    {
        $this->installBaseline(self::OLD_INSTALL);
        $this->connection->executeStatement($this->connection->getDatabasePlatform()->getDropTableSQL(self::OLD_INSTALL . 'migration_versions'));
        $isMySQL = $this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
        $this->assertCount($isMySQL ? 1 : 0, $this->getIndexesOnTagOfImages(self::OLD_INSTALL));

        $migrator = $this->createMigrator(self::OLD_INSTALL);
        $migrator->migrate();

        $this->assertCount(1, $this->getIndexesOnTagOfImages(self::OLD_INSTALL));

        $dependencyFactory = $migrator->createDependencyFactory();
        $plan = $dependencyFactory->getMigrationPlanCalculator()->getPlanForVersions([new Version(self::IMAGE_TAG_INDEX)], Direction::DOWN);
        $dependencyFactory->getMigrator()->migrate($plan, new MigratorConfiguration());

        $this->assertCount($isMySQL ? 1 : 0, $this->getIndexesOnTagOfImages(self::OLD_INSTALL));
    }

    public function testTheParametersOfTheConfigurationFilesAreMovedToTheDatabase(): void
    {
        $this->installBaseline(self::OLD_INSTALL);
        $this->connection->executeStatement($this->connection->getDatabasePlatform()->getDropTableSQL(self::OLD_INSTALL . 'migration_versions'));
        $this->connection->insert(self::OLD_INSTALL . 'config', ['param' => 'top_number', 'value' => '30', 'type' => 'integer']);
        new Filesystem()->dumpFile($this->installationDir . '/local/config/config.inc.php', <<<'PHP'
            <?php
            $conf['top_number'] = 50;
            $conf['anti-flood_time'] = 100;
            $conf['guest_access'] = false;
            $conf['level_separator'] = ' > ';
            $conf['picture_ext'] = ['jpg', 'rw2'];
            $conf['file_ext'] = array_merge($conf['picture_ext'], ['pdf']);
            $conf['rate_items'] = 'not a list';
            $conf['nbm_max_treatment_timeout_percent'] = 0.5;
            $conf['never_delete_originals'] = true;
            $conf['smtp_host'] = 'localhost:1025';
            ?>
            Not a part of the configuration
            PHP);

        $this->expectOutputString('');
        $this->createMigrator(self::OLD_INSTALL)->migrate();

        $config = $this->connection->fetchAllAssociativeIndexed(sprintf('SELECT param, value, type FROM %sconfig', self::OLD_INSTALL));
        $this->assertSame(['value' => '30', 'type' => 'integer'], $config['top_number'], 'The database had priority over the files.');
        $this->assertSame(['value' => '100', 'type' => 'integer'], $config['anti-flood_time']);
        $this->assertSame(['value' => 'false', 'type' => 'boolean'], $config['guest_access']);
        $this->assertSame(['value' => ' > ', 'type' => 'string'], $config['level_separator']);
        $this->assertSame(['value' => '["jpg","rw2","pdf"]', 'type' => 'json'], $config['file_ext']);
        $this->assertSame(['value' => '[0,1,2,3,4,5]', 'type' => 'json'], $config['rate_items'], 'The default value replaces a value that is not valid.');
        $this->assertSame(['value' => '0.5', 'type' => 'json'], $config['nbm_max_treatment_timeout_percent']);
        $this->assertSame(['value' => 'true', 'type' => 'boolean'], $config['never_delete_originals']);
        $this->assertSame(['value' => 'medium', 'type' => 'string'], $config['derivative_default_size'], 'A parameter that is not in the local file gets its default value.');
        $this->assertArrayNotHasKey('smtp_host', $config);
        $this->assertArrayNotHasKey('mail_sender_email', $config);
    }

    public function testANewInstallationHasTheParametersOfAnUpgradedOne(): void
    {
        $this->createMigrator(self::NEW_INSTALL)->migrate();
        $this->assertSame([], $this->connection->fetchFirstColumn(sprintf('SELECT param FROM %sconfig', self::NEW_INSTALL)));
        $sql = (string) preg_replace('/^--.*$/m', '', (string) file_get_contents($this->rootProjectDir . '/install/config.sql'));
        foreach (array_filter(array_map(trim(...), explode(";\n", $sql))) as $query) {
            $this->connection->executeStatement(str_replace('phyxo_config', self::NEW_INSTALL . 'config', $query));
        }

        $this->installBaseline(self::OLD_INSTALL);
        $this->connection->insert(self::OLD_INSTALL . 'config', ['param' => 'gallery_title', 'type' => 'string', 'value' => 'My gallery']);
        $this->createMigrator(self::OLD_INSTALL)->migrate();

        $installed = $this->connection->fetchAllAssociativeIndexed(sprintf('SELECT param, value, type FROM %sconfig', self::NEW_INSTALL));
        $upgraded = $this->connection->fetchAllAssociativeIndexed(sprintf('SELECT param, value, type FROM %sconfig', self::OLD_INSTALL));
        foreach (array_keys(Version20261230120000::PARAMETERS) as $param) {
            $this->assertSame($installed[$param] ?? null, $upgraded[$param], $param);
        }
    }

    public function testTheWatermarksAreMovedToTheUploadDirectory(): void
    {
        $this->installBaseline(self::OLD_INSTALL);
        $watermark = new WatermarkParams()->setFile('local/watermarks/été "2026".png')->setOpacity(40);
        $this->connection->insert(self::OLD_INSTALL . 'config', ['param' => 'derivatives', 'type' => 'base64', 'value' => base64_encode(serialize(['w' => $watermark, 'q' => 80]))]);
        $fs = new Filesystem();
        $fs->dumpFile($this->installationDir . '/local/watermarks/été "2026".png', 'used');
        $fs->dumpFile($this->installationDir . '/local/watermarks/other.png', 'other');
        $fs->dumpFile($this->installationDir . '/upload/watermarks/other.png', 'already there');

        $this->createMigrator(self::OLD_INSTALL)->migrate();

        $this->assertStringEqualsFile($this->installationDir . '/upload/watermarks/été "2026".png', 'used');
        $this->assertStringEqualsFile($this->installationDir . '/upload/watermarks/other.png', 'already there');
        $this->assertFileExists($this->installationDir . '/local/watermarks/été "2026".png');
        $value = $this->connection->fetchOne(sprintf("SELECT value FROM %sconfig WHERE param = 'derivatives'", self::OLD_INSTALL));
        $this->assertIsString($value);
        $this->assertEquals(['w' => $watermark->setFile('upload/watermarks/été "2026".png'), 'q' => 80], unserialize((string) base64_decode($value, true)));
    }

    public function testAThemeWatermarkIsKept(): void
    {
        $this->installBaseline(self::OLD_INSTALL);
        $derivatives = base64_encode(serialize(['w' => new WatermarkParams()->setFile('themes/treflez/watermarks/logo.png')]));
        $this->connection->insert(self::OLD_INSTALL . 'config', ['param' => 'derivatives', 'type' => 'base64', 'value' => $derivatives]);

        $this->createMigrator(self::OLD_INSTALL)->migrate();

        $this->assertSame($derivatives, $this->connection->fetchOne(sprintf("SELECT value FROM %sconfig WHERE param = 'derivatives'", self::OLD_INSTALL)));
        $this->assertDirectoryDoesNotExist($this->installationDir . '/upload/watermarks');
    }

    public function testTheParametersThatNoPageUsesAreRemoved(): void
    {
        $this->installBaseline(self::OLD_INSTALL);
        foreach (['page_banner' => '<h1>%gallery_title%</h1>', 'week_starts_on' => 'monday', 'gallery_title' => 'My gallery'] as $param => $value) {
            $this->connection->insert(self::OLD_INSTALL . 'config', ['param' => $param, 'type' => 'string', 'value' => $value]);
        }

        $this->createMigrator(self::OLD_INSTALL)->migrate();

        $this->assertSame(['gallery_title'], $this->connection->fetchFirstColumn(sprintf("SELECT param FROM %sconfig WHERE param IN ('page_banner', 'week_starts_on', 'gallery_title')", self::OLD_INSTALL)));
    }

    public function testTheParametersOfTheLoginAndOfTheDeletionAreAdded(): void
    {
        $this->installBaseline(self::OLD_INSTALL);
        foreach (['gallery_title' => 'My gallery', 'authorize_remembering' => 'false'] as $param => $value) {
            $this->connection->insert(self::OLD_INSTALL . 'config', ['param' => $param, 'type' => $value === 'false' ? 'boolean' : 'string', 'value' => $value]);
        }

        $this->createMigrator(self::OLD_INSTALL)->migrate();

        $this->assertSame(
            ['authorize_remembering' => 'false', 'never_delete_originals' => 'false'],
            $this->connection->fetchAllKeyValue(sprintf("SELECT param, value FROM %sconfig WHERE param IN ('authorize_remembering', 'never_delete_originals') ORDER BY param", self::OLD_INSTALL))
        );
    }

    public function testLegacyForeignKeysArePrefixed(): void
    {
        if (!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            $this->markTestSkipped('Only the MySQL schema has foreign keys.');
        }

        // an installation made before 5.0.0, whose foreign keys have the names generated by Doctrine (FK_<hash>);
        // FK_OLD_<hash> here, FK_<hash> being the names of the foreign keys of the tables of the other tests
        $this->installBaseline(self::OLD_INSTALL);
        $platform = $this->connection->getDatabasePlatform();
        $expected = [];
        foreach ($this->getForeignKeys(self::OLD_INSTALL) as $name => [$table, $foreignKey]) {
            $hash = substr($name, strlen(self::OLD_INSTALL . 'fk_'));
            $this->connection->executeStatement($platform->getDropForeignKeySQL($name, $table));
            $this->connection->executeStatement($platform->getCreateForeignKeySQL($foreignKey->edit()->setUnquotedName('FK_OLD_' . $hash)->create(), $table));
            $expected[] = self::OLD_INSTALL . 'fk_OLD_' . $hash;
        }

        $this->assertNotEmpty($expected);

        $this->assertSame([self::DROP_UPGRADE_TABLE, self::PREFIX_FOREIGN_KEYS, self::SQLITE_FEED_UUID, self::NAME_SHIPPED_LANGUAGES, self::FEED_UUID, self::API_TOKENS, self::FORGET_MENU_COUNTERS, self::RENAME_TAG_PERMISSION_KEYS, self::TAG_PROPOSALS, self::OLD_TAG_MODERATION_KEYS, self::IMAGE_TAG_INDEX, self::CONFIGURATION_FILES, self::WATERMARKS_IN_UPLOAD, self::UNUSED_PARAMETERS, self::LOGIN_AND_DELETION_PARAMETERS, self::API_TOKEN_SCOPES], $this->createMigrator(self::OLD_INSTALL)->migrate());

        // and the tables created after 5.0 get prefixed names from their migrations
        $expected[] = self::OLD_INSTALL . 'fk_api_tokens_user_id';
        $expected[] = self::OLD_INSTALL . 'fk_tag_proposals_image_id';
        $expected[] = self::OLD_INSTALL . 'fk_tag_proposals_tag_id';
        $expected[] = self::OLD_INSTALL . 'fk_tag_proposals_proposed_by';

        $foreignKeys = $this->getForeignKeys(self::OLD_INSTALL);
        $names = array_keys($foreignKeys);
        sort($names);
        sort($expected);
        $this->assertSame($expected, $names);

        // a foreign key is created again with the same definition
        [$table, $foreignKey] = $foreignKeys[self::OLD_INSTALL . 'fk_OLD_C7AC9FB4FE54D947'];
        $this->assertSame(self::OLD_INSTALL . 'user_group', $table);
        $this->assertSame(ReferentialAction::CASCADE, $foreignKey->getOnDeleteAction());
        $this->assertSame(self::OLD_INSTALL . 'groups', $foreignKey->getReferencedTableName()->getUnqualifiedName()->getValue());
    }

    public function testMigrationNeedsPrefix(): void
    {
        $migration = new Version20261215000001($this->connection, new NullLogger());

        $this->expectException(LogicException::class);
        $migration->up($this->connection->createSchemaManager()->introspectSchema());
    }

    private function createMigrator(string $prefix): DatabaseMigrator
    {
        return new DatabaseMigrator($this->connection, $prefix, $this->installationDir);
    }

    /**
     * Runs the baseline only: the schema of Phyxo 5.0.0.
     */
    private function installBaseline(string $prefix): void
    {
        $dependencyFactory = $this->createMigrator($prefix)->createDependencyFactory();
        $dependencyFactory->getMetadataStorage()->ensureInitialized();
        $plan = $dependencyFactory->getMigrationPlanCalculator()->getPlanForVersions([new Version(DatabaseMigrator::BASELINE)], Direction::UP);
        $dependencyFactory->getMigrator()->migrate($plan, new MigratorConfiguration());
    }

    /**
     * Foreign keys of the tables with the given prefix, by name.
     *
     * @param non-empty-string $prefix
     *
     * @return array<string, array{string, ForeignKeyConstraint}> the table and the foreign key
     */
    private function getForeignKeys(string $prefix): array
    {
        $schemaManager = $this->connection->createSchemaManager();
        $foreignKeys = [];
        foreach ($this->getTableNames($prefix) as $name) {
            foreach ($schemaManager->introspectTableForeignKeyConstraintsByUnquotedName($prefix . $name) as $foreignKey) {
                $foreignKeyName = $foreignKey->getObjectName()?->getIdentifier()->getValue();
                $this->assertNotNull($foreignKeyName);
                $foreignKeys[$foreignKeyName] = [$prefix . $name, $foreignKey];
            }
        }

        return $foreignKeys;
    }

    /**
     * @param non-empty-string $prefix
     *
     * @return list<Index>
     */
    private function getIndexesOnTagOfImages(string $prefix): array
    {
        return array_values(array_filter(
            $this->connection->createSchemaManager()->introspectTableIndexesByUnquotedName($prefix . 'image_tag'),
            static fn (Index $index): bool => strtolower($index->getIndexedColumns()[0]->getColumnName()->getIdentifier()->getValue()) === 'tag_id'
        ));
    }

    /**
     * Names of the tables with the given prefix, without the prefix.
     *
     * @return list<string>
     */
    private function getTableNames(string $prefix): array
    {
        $names = [];
        foreach ($this->connection->createSchemaManager()->introspectTableNames() as $name) {
            $value = strtolower($name->getUnqualifiedName()->getValue());
            if (str_starts_with($value, $prefix)) {
                $names[] = $this->unprefix($value, $prefix);
            }
        }

        sort($names);

        return $names;
    }

    /**
     * @param array<Column> $columns
     *
     * @return list<string>
     */
    private function getColumnNames(array $columns): array
    {
        $names = array_map(static fn (Column $column): string => strtolower($column->getObjectName()->getIdentifier()->getValue()), array_values($columns));
        sort($names);

        return $names;
    }

    private function getName(Table $table): string
    {
        return strtolower($table->getObjectName()->getUnqualifiedName()->getValue());
    }

    private function unprefix(string $name, string $prefix): string
    {
        return str_starts_with($name, $prefix) ? substr($name, strlen($prefix)) : $name;
    }

    private function dropTables(string $prefix): void
    {
        $platform = $this->connection->getDatabasePlatform();
        $tables = array_map(static fn (string $name): string => $prefix . $name, $this->getTableNames($prefix));

        if ($platform instanceof AbstractMySQLPlatform) {
            $this->connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        }

        foreach ($tables as $table) {
            $sql = $platform->getDropTableSQL($table);
            $this->connection->executeStatement($platform instanceof PostgreSQLPlatform ? $sql . ' CASCADE' : $sql);
        }

        if ($platform instanceof AbstractMySQLPlatform) {
            $this->connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
        }

        if ($platform instanceof PostgreSQLPlatform) {
            foreach ($this->connection->createSchemaManager()->introspectSequences() as $sequence) {
                $name = $sequence->getObjectName()->getUnqualifiedName()->getValue();
                if (str_starts_with(strtolower($name), $prefix)) {
                    $this->connection->executeStatement($platform->getDropSequenceSQL($name));
                }
            }
        }
    }
}
