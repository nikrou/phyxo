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

namespace App\Install;

use App\Doctrine\Migrations\DatabaseMigrator;
use App\Doctrine\ProjectDirEnvVarProcessor;
use App\Services\ThemeAssetsPublisher;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\TableExistsException;
use Doctrine\DBAL\Tools\DsnParser;
use Exception;
use Phyxo\Language\Languages;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

class PhyxoInstaller
{
    private string $localEnvFile = '';

    /** @var array<string, array{engine:string, function_available?:string, class_available?:string}> */
    private array $dblayers = [
        'mysql' => [
            'engine' => 'MySQL, MariaDB, Percona Server, ...',
            'function_available' => 'mysqli_connect',
        ],

        'pgsql' => [
            'engine' => 'PostgreSQL',
            'function_available' => 'pg_connect',
        ],

        'sqlite' => [
            'engine' => 'SQLite',
            'class_available' => 'PDO',
        ],
    ];

    /**
     * The layers, by DBAL driver.
     */
    private const array DRIVER_LAYERS = ['pdo_mysql' => 'mysql', 'pdo_pgsql' => 'pgsql', 'pdo_sqlite' => 'sqlite'];

    /**
     * The schemes of a database URL, as DoctrineBundle maps them to DBAL drivers.
     */
    private const array SCHEME_DRIVERS = [
        'mysql' => 'pdo_mysql',
        'mysql2' => 'pdo_mysql',
        'mariadb' => 'pdo_mysql',
        'pgsql' => 'pdo_pgsql',
        'postgres' => 'pdo_pgsql',
        'postgresql' => 'pdo_pgsql',
        'sqlite' => 'pdo_sqlite',
        'sqlite3' => 'pdo_sqlite',
    ];

    public function __construct(
        private readonly string $phyxoVersion,
        private readonly string $rootProjectDir,
        private readonly string $translationsDir,
        private readonly string $defaultTheme,
        private readonly string $prefix,
        private readonly TranslatorInterface $translator,
        private readonly ThemeAssetsPublisher $themeAssetsPublisher,
    ) {
        $this->localEnvFile = sprintf('%s/.env.local', $this->rootProjectDir);
    }

    /**
     * @return array<string, string>
     */
    public function availableEngines(): array
    {
        return array_map(
            fn ($dblayer): string => $dblayer['engine'],
            array_filter($this->dblayers, fn ($dblayer): bool => (isset($dblayer['function_available']) && function_exists($dblayer['function_available']))
            || (isset($dblayer['class_available']) && class_exists($dblayer['class_available'])))
        );
    }

    /**
     * @param array<string, mixed> $db_params
     */
    public function getDatabaseErrorMessage(Throwable $exception, array $db_params): string
    {
        if (!$exception instanceof DriverException) {
            return $exception->getMessage();
        }

        $param = fn (string $name): string => is_scalar($db_params[$name] ?? null) ? (string) $db_params[$name] : '';
        $parameters = [
            'host' => $param('db_host'),
            'user' => $param('db_user'),
            'database' => $param('db_name'),
            'prefix' => $param('db_prefix'),
        ];
        $code = $exception->getCode();
        $sqlState = $exception->getSQLState();

        $message = match (true) {
            $exception instanceof TableExistsException => 'Tables prefixed with "{prefix}" already exist in database "{database}". Choose another prefix or empty the database.',
            in_array($code, [1045, 1698], true) || in_array($sqlState, ['28000', '28P01'], true) => 'Access denied for user "{user}". Check the user name and the password.',
            $code === 1044 || $sqlState === '42501' => 'User "{user}" is not allowed to access database "{database}".',
            $code === 1049 || $sqlState === '3D000' => 'Database "{database}" does not exist. It must be created before installing Phyxo.',
            in_array($code, [2002, 2005, 2006], true) => 'Cannot connect to database server "{host}". Check the host name and that the server is running.',
            default => null,
        };

        if ($message === null) {
            return $this->translator->trans('Database error: {message}', ['message' => $exception->getMessage()], 'install');
        }

        return $this->translator->trans($message, $parameters, 'install');
    }

    /**
     * Connection parameters of a database URL (DATABASE_URL), whose %kernel.project_dir% is resolved as Phyxo does (see ProjectDirEnvVarProcessor).
     *
     * @return array{driver: 'pdo_mysql'|'pdo_pgsql'|'pdo_sqlite', host?: string, port?: int, user?: string, password?: string, dbname?: string, path?: string, serverVersion?: string, charset?: string}
     */
    public function getConnectionParamsFromDsn(string $dsn): array
    {
        $params = new DsnParser(self::SCHEME_DRIVERS)->parse(str_replace(ProjectDirEnvVarProcessor::PLACEHOLDER, $this->rootProjectDir, $dsn));

        $driver = $params['driver'] ?? null;
        if (!is_string($driver) || !isset(self::DRIVER_LAYERS[$driver])) {
            // the scheme only: the URL holds the password
            throw new Exception(sprintf('Unsupported database URL scheme "%s" (one of: %s).', strstr($dsn, ':', true) ?: '', implode(', ', array_keys(self::SCHEME_DRIVERS))));
        }

        $connectionParams = ['driver' => $driver];
        foreach (['host', 'user', 'password', 'dbname', 'path', 'serverVersion', 'charset'] as $name) {
            if (isset($params[$name]) && is_string($params[$name]) && $params[$name] !== '') {
                $connectionParams[$name] = $params[$name];
            }
        }

        // DsnParser gives "localhost" as the host of an SQLite database: it has none
        if ($driver === 'pdo_sqlite') {
            unset($connectionParams['host']);
        }

        if (isset($params['port'])) {
            $connectionParams['port'] = (int) $params['port'];
        }

        return $connectionParams;
    }

    /**
     * @param array<string, mixed> $db_params
     */
    public function installDatabase(array $db_params = []): void
    {
        $config = new Configuration();
        if (!empty($db_params['dsn'])) {
            $connectionParams = $this->getConnectionParamsFromDsn((string) $db_params['dsn']);
            $db_params['db_layer'] = self::DRIVER_LAYERS[$connectionParams['driver']];
            $db_params['db_host'] = $connectionParams['host'] ?? '';
            $db_params['db_user'] = $connectionParams['user'] ?? '';
            $db_params['db_password'] = $connectionParams['password'] ?? '';
            $db_params['db_name'] = $connectionParams['dbname'] ?? basename($connectionParams['path'] ?? '');
        } else {
            $driver = match ($db_params['db_layer']) {
                'mysql' => 'pdo_mysql',
                'pgsql' => 'pdo_pgsql',
                'sqlite' => 'pdo_sqlite',
                default => throw new Exception(sprintf('Unsupported database layer "%s"', is_scalar($db_params['db_layer']) ? $db_params['db_layer'] : get_debug_type($db_params['db_layer']))),
            };

            $connectionParams = [
                'dbname' => (string) $db_params['db_name'],
                'user' => (string) $db_params['db_user'],
                'password' => (string) $db_params['db_password'],
                'host' => (string) $db_params['db_host'],
                'driver' => $driver,
                'path' => '',
            ];
            if ($db_params['db_layer'] === 'sqlite') {
                $connectionParams['path'] = sprintf('%s/db/%s', $this->rootProjectDir, $db_params['db_name']);
            }
        }

        if ($db_params['db_layer'] === 'sqlite') {
            if (!isset($connectionParams['path'])) {
                throw new Exception('The database URL must give the path of the SQLite database.');
            }

            $fs = new Filesystem();
            $fs->touch($connectionParams['path']);
            $fs->chmod($connectionParams['path'], 0666);
        }

        $conn = DriverManager::getConnection($connectionParams, $config);

        // tables creation, by the migrations: not over an existing installation, which they would take for one to upgrade
        $db_prefix = (string) $db_params['db_prefix'];
        if ($conn->createSchemaManager()->tablesExist([$db_prefix . 'config'])) {
            throw new Exception($this->translator->trans('Tables prefixed with "{prefix}" already exist in database "{database}". Choose another prefix or empty the database.', ['prefix' => $db_prefix, 'database' => (string) $db_params['db_name']], 'install'));
        }

        // before the tables: an installation that fails after their creation cannot be started again
        $this->themeAssetsPublisher->publish($this->defaultTheme);

        new DatabaseMigrator($conn, $db_prefix, $this->rootProjectDir)->migrate();

        // We fill the tables with basic informations
        $config_queries = $this->getQueriesFromFile(
            $db_params['db_layer'],
            $this->rootProjectDir . '/install/config.sql',
            $this->prefix,
            $db_params['db_prefix']
        );
        foreach ($config_queries as $query) {
            $conn->executeQuery($query);
        }

        $raw_query = 'INSERT INTO phyxo_config (param, type, value, comment) VALUES(:param, :type, :value, :comment)';
        $raw_query = str_replace($this->prefix, $db_params['db_prefix'], $raw_query);

        $statement = $conn->prepare($raw_query);

        $statement->bindValue('param', 'secret_key');
        $statement->bindValue('type', 'string');
        $statement->bindValue('value', md5(random_bytes(15)));
        $statement->bindValue('comment', 'a secret key specific to the gallery for internal use');
        $statement->executeStatement();

        // version of the code whose migrations were applied, see SchemaUpgradeSubscriber
        $statement->bindValue('param', 'phyxo_db_version');
        $statement->bindValue('type', 'string');
        $statement->bindValue('value', $this->phyxoVersion);
        $statement->bindValue('comment', '');
        $statement->executeStatement();

        $statement->bindValue('param', 'gallery_title');
        $statement->bindValue('type', 'string');
        $statement->bindValue('value', $this->translator->trans('Just another Phyxo gallery', [], 'install'));
        $statement->bindValue('comment', '');
        $statement->executeStatement();

        $statement->bindValue('param', 'page_banner');
        $statement->bindValue('type', 'string');
        $statement->bindValue('value', '<h1>%gallery_title%</h1><p>' . $this->translator->trans('Welcome to my photo gallery', [], 'install') . '</p>');
        $statement->bindValue('comment', '');
        $statement->executeStatement();

        $raw_query = 'INSERT INTO phyxo_languages (id, version, name) VALUES(:id, :version, :name)';
        $raw_query = str_replace($this->prefix, $db_params['db_prefix'], $raw_query);

        $statement = $conn->prepare($raw_query);

        $languages = new Languages();
        $languages->setRootPath($this->translationsDir);
        foreach ($languages->getFsLanguages() as $language_code => $fs_language) {
            $statement->bindValue('id', $language_code);
            $statement->bindValue('version', $fs_language['version']);
            $statement->bindValue('name', $fs_language['name']);
            $statement->executeStatement();
        }

        // activate default theme
        $raw_query = 'INSERT INTO phyxo_themes (id, version, name) VALUES(:id, :version, :name)';
        $raw_query = str_replace($this->prefix, $db_params['db_prefix'], $raw_query);

        $statement = $conn->prepare($raw_query);
        $statement->bindValue('id', $this->defaultTheme);
        $statement->bindValue('version', $this->phyxoVersion);
        $statement->bindValue('name', $this->defaultTheme);
        $statement->executeStatement();

        if (!empty($db_params['dsn'])) {
            // the URL given, as Doctrine reads it
            $database_url = (string) $db_params['dsn'];
        } elseif ($db_params['db_layer'] !== 'sqlite') {
            $database_url = sprintf(
                '%s://%s:%s@%s/%s?serverVersion=%s',
                $db_params['db_layer'],
                $db_params['db_user'],
                urlencode((string) $db_params['db_password']),
                $db_params['db_host'],
                $db_params['db_name'],
                // the full version: DBAL needs "MariaDB" in it to pick the MariaDB platform
                urlencode($conn->getServerVersion())
            );
        } else {
            $database_url = sprintf('sqlite:///%s/db/%s', $this->rootProjectDir, $db_params['db_name']);
        }

        $file_content = "\n";
        $file_content .= 'DATABASE_URL=' . $this->quoteEnvValue($database_url) . "\n";
        $file_content .= 'DATABASE_PREFIX=' . $this->quoteEnvValue((string) $db_params['db_prefix']) . "\n\n";

        $temporayFile = $this->localEnvFile . '.tmp';
        file_put_contents($temporayFile, $file_content, FILE_APPEND);
        if (!is_readable($temporayFile)) {
            throw new Exception($this->translator->trans('Cannot create database configuration file "{filename}"', ['filename' => $temporayFile], 'install'));
        }
    }

    /**
     * Dotenv runs the commands and replaces the variables of a value, except between single quotes, where a single quote cannot be escaped.
     */
    private function quoteEnvValue(string $value): string
    {
        return "'" . str_replace("'", "'\"'\"'", $value) . "'";
    }

    /**
     * Returns queries from an SQL file.
     * Before returting a query, $replaced is... replaced by $replacing. This is
     * useful when the SQL file contains generic words. Drop table queries are not returned.
     *
     * @return array<string>
     */
    protected function getQueriesFromFile(string $dblayer, string $filepath, string $replaced, string $replacing): array
    {
        $queries = [];

        $sql_lines = file($filepath) ?: [];
        $query = '';
        foreach ($sql_lines as $sql_line) {
            $sql_line = trim($sql_line);
            if (preg_match('/(^--|^$)/', $sql_line)) {
                continue;
            }

            $query .= ' ' . $sql_line;
            // if we reached the end of query, we execute it and reinitialize the variable "query"
            if (preg_match('/;$/', $sql_line)) {
                $query = trim($query);
                $query = str_replace($replaced, $replacing, $query);
                // we don't execute "DROP TABLE" queries
                if (!preg_match('/^DROP TABLE/i', $query)) {
                    if ($dblayer === 'mysql' && preg_match('/^(CREATE TABLE .*)[\s]*;[\s]*/im', $query, $matches)) {
                        $query = $matches[1] . ' DEFAULT CHARACTER SET utf8;';
                    }

                    $queries[] = $query;
                }

                $query = '';
            }
        }

        return $queries;
    }
}
