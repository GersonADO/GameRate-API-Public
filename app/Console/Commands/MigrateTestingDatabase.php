<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Env;
use PDO;
use Pdo\Mysql;
use RuntimeException;
use Throwable;

class MigrateTestingDatabase extends Command
{
    private const MIGRATIONS = [
        '0001_01_01_000000_create_users_table',
        '0001_01_01_000001_create_cache_table',
        '0001_01_01_000002_create_jobs_table',
        '2026_10_29_023843_create_personal_access_tokens_table',
        '2026_11_04_233932_create_games_table',
        '2026_11_04_233933_create_genres_table',
        '2026_11_04_233934_create_game_genre_table',
        '2026_11_04_233935_create_reviews_table',
        '2026_11_04_233936_create_favorites_table',
    ];

    protected $signature = 'testing:migrate-initial';

    protected $description = 'Install the reviewed migrations after checking the gamerate_testing target and visible schema objects';

    /**
     * Laravel has already bootstrapped here; dotenv loading errors are outside this handler.
     */
    public function handle(): int
    {
        $migrationStarted = false;

        try {
            $this->assertEnvironment();
            $this->requireCondition(extension_loaded('pdo_mysql'), 'The pdo_mysql extension is required.');

            $configuration = config('database.connections.mysql');
            $this->assertDatabaseConfiguration($configuration);

            /** @var DatabaseManager $database */
            $database = $this->laravel->make('db');
            $this->requireCondition($database->getConnections() === [], 'Previously resolved database connections are not allowed.');

            $connection = $this->laravel->make('db.factory')->make($configuration, 'mysql');
            $pdo = $connection->getPdo();
            $this->requireCondition($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql', 'The effective PDO driver must be mysql.');
            $this->assertServer($pdo);
            $this->restrictConnections($database, $connection, $pdo);
            $this->assertEmptySchema($pdo);

            /** @var Migrator $migrator */
            $migrator = $this->laravel->make('migrator');
            $directory = $this->laravel->databasePath('migrations');
            $this->requireCondition(is_dir($directory) && ! is_link($directory), 'The project migrations directory must not be redirected.');
            $files = $migrator->getMigrationFiles([$directory]);
            $this->requireCondition(array_keys($files) === self::MIGRATIONS, 'The migration list has changed and requires a new review.');

            foreach ($files as $file) {
                $this->requireCondition(is_file($file) && is_readable($file) && ! is_link($file), 'Each migration must be a readable project file without symbolic links.');
            }

            foreach ($files as $file) {
                $migration = require $file;
                $this->requireCondition($migration instanceof Migration && in_array($migration->getConnection(), [null, 'mysql'], true), 'Migrations may only use the mysql testing connection.');
            }

            $migrator->usingConnection('mysql', function () use ($migrator, $files, $pdo, &$migrationStarted): void {
                $this->assertEnvironment();
                $this->assertDatabaseConfiguration(config('database.connections.mysql'));
                $this->assertServer($pdo);
                $this->assertEmptySchema($pdo);

                $migrationStarted = true;
                $migrator->getRepository()->createRepository();
                $migrator->setOutput($this->output)->run(array_values($files));
                $this->assertMigrationHistory($pdo);
            });
        } catch (Throwable) {
            $this->error($migrationStarted
                ? 'Migration or final verification failed. The testing schema may be partially installed or inconsistent; inspect it before any further action. No automatic cleanup was attempted.'
                : 'Preflight failed. No migration was started. Exception details were suppressed to protect credentials.');

            return self::FAILURE;
        }

        $this->info('The reviewed migrations were installed on gamerate_testing and their exact history was verified.');

        return self::SUCCESS;
    }

    private function assertEnvironment(): void
    {
        $expectedPath = dirname(__DIR__, 3).'/.env.testing';
        $expectedFile = realpath($expectedPath);

        $this->requireCondition(
            Env::get('APP_ENV') === 'testing' && $this->laravel->environment('testing') && config('app.env') === 'testing',
            'APP_ENV and the effective Laravel environment must be testing.',
        );
        $this->requireCondition(
            in_array($this->option('env'), [null, 'testing'], true)
                && $expectedFile !== false && is_file($expectedPath) && is_readable($expectedPath) && ! is_link($expectedPath)
                && $this->laravel->environmentFile() === '.env.testing'
                && realpath($this->laravel->environmentFilePath()) === $expectedFile,
            'Laravel must select the readable project .env.testing file without symbolic links.',
        );
        $this->requireCondition(! $this->laravel->configurationIsCached(), 'Cached configuration is not allowed.');

        foreach ([$this->laravel->bootstrapPath('cache/config.php'), $this->laravel->getCachedConfigPath()] as $path) {
            $this->requireCondition(! file_exists($path) && ! is_link($path), 'Configuration cache files and symbolic links are not allowed.');
        }

        $this->requireCondition(config('database.default') === 'mysql', 'The default connection must be mysql.');
        $this->requireCondition(config('database.migrations.table') === 'migrations', 'An alternative migration repository table is not allowed.');

        foreach (['DB_URL', 'DB_SOCKET'] as $variable) {
            $this->requireCondition(in_array(Env::get($variable), [null, ''], true), 'Database URL and socket environment overrides are not allowed.');
        }
    }

    private function assertDatabaseConfiguration(mixed $configuration): void
    {
        $this->requireCondition(is_array($configuration), 'The mysql connection configuration is missing.');

        foreach ([
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'database' => 'gamerate_testing',
            'username' => 'gamerate_test_runner',
            'prefix' => '',
        ] as $key => $expected) {
            $this->requireCondition(($configuration[$key] ?? null) === $expected, 'The testing database '.$key.' does not match the allowed value.');
        }

        $this->requireCondition(in_array($configuration['port'] ?? null, [3306, '3306'], true), 'The testing MySQL port must be 3306.');
        $this->requireCondition(in_array($configuration['engine'] ?? null, [null, 'InnoDB'], true), 'A storage engine override other than InnoDB is not allowed.');

        foreach (['url', 'unix_socket'] as $key) {
            $this->requireCondition(in_array($configuration[$key] ?? null, [null, ''], true), 'Database URL and socket configuration overrides are not allowed.');
        }

        foreach (['read', 'write', 'direct'] as $key) {
            $this->requireCondition(! array_key_exists($key, $configuration), 'Separate read, write or direct database configurations are not allowed.');
        }

        $options = $configuration['options'] ?? [];
        $this->requireCondition(
            is_array($options) && array_diff(array_keys($options), [Mysql::ATTR_SSL_CA]) === [],
            'Only the existing TLS CA PDO option is allowed; initialization commands and persistent connections are not allowed.',
        );
    }

    private function restrictConnections(DatabaseManager $database, Connection $connection, PDO $pdo): void
    {
        foreach (array_unique([...array_keys(config('database.connections')), ...$database->supportedDrivers()]) as $name) {
            $database->extend($name, static function (): never {
                throw new RuntimeException('Alternative database connections are not allowed.');
            });
        }

        $database->extend('mysql', function (array $configuration, string $name) use ($connection): Connection {
            $this->requireCondition($name === 'mysql', 'Alternative mysql connection names are not allowed.');
            $this->assertDatabaseConfiguration($configuration);

            return $connection;
        });

        $database->setReconnector(static function (): never {
            throw new RuntimeException('Automatic database reconnection is not allowed during initial migration.');
        });

        $connection->beforeExecuting(function (string $query, array $bindings, Connection $activeConnection) use ($pdo): void {
            $this->assertEnvironment();
            $this->assertDatabaseConfiguration($activeConnection->getConfig());
            $this->assertDatabaseConfiguration(config('database.connections.mysql'));
            $this->requireCondition(
                $activeConnection->getNameWithReadWriteType() === 'mysql' && $activeConnection->getPdo() === $pdo,
                'Migrations must keep the original verified mysql PDO connection.',
            );
            $this->assertIdentity($pdo);
        });
    }

    private function assertIdentity(PDO $pdo): void
    {
        $identity = $this->selectOne($pdo, 'SELECT DATABASE() AS selected_database, CURRENT_USER() AS authenticated_account');

        $this->requireCondition(($identity['selected_database'] ?? null) === 'gamerate_testing', 'The selected database must be gamerate_testing.');
        $this->requireCondition(($identity['authenticated_account'] ?? null) === 'gamerate_test_runner@127.0.0.1', 'The authenticated account must be gamerate_test_runner@127.0.0.1.');
    }

    private function assertServer(PDO $pdo): void
    {
        $this->assertIdentity($pdo);
        $server = $this->selectOne($pdo, 'SELECT VERSION() AS server_version, @@GLOBAL.default_storage_engine AS global_engine, @@SESSION.default_storage_engine AS session_engine, CURRENT_ROLE() AS active_roles');

        $this->requireCondition(
            preg_match('/\A(8\.\d+\.\d+)(?:[-.].*)?\z/', (string) ($server['server_version'] ?? ''), $version) === 1
                && version_compare($version[1], '8.0.16', '>='),
            'MySQL 8.0.16 or later within major version 8 is required.',
        );
        $this->requireCondition(($server['global_engine'] ?? null) === 'InnoDB' && ($server['session_engine'] ?? null) === 'InnoDB', 'Both global and session default storage engines must be InnoDB.');
        $this->requireCondition(($server['active_roles'] ?? null) === 'NONE', 'Active MySQL roles are not allowed for this restricted account.');

        $engine = $this->selectOne($pdo, "SELECT SUPPORT AS engine_support, TRANSACTIONS AS transactions_support, SAVEPOINTS AS savepoints_support FROM information_schema.ENGINES WHERE ENGINE = 'InnoDB'");
        $this->requireCondition(
            in_array($engine['engine_support'] ?? null, ['YES', 'DEFAULT'], true)
                && ($engine['transactions_support'] ?? null) === 'YES' && ($engine['savepoints_support'] ?? null) === 'YES',
            'InnoDB with transactions and savepoints must be available.',
        );
    }

    private function assertEmptySchema(PDO $pdo): void
    {
        $objects = $this->selectOne($pdo, <<<'SQL'
            SELECT
                (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'gamerate_testing')
                + (SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = 'gamerate_testing')
                + (SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = 'gamerate_testing')
                + (SELECT COUNT(*) FROM information_schema.EVENTS WHERE EVENT_SCHEMA = 'gamerate_testing')
                AS object_count
            SQL);

        $this->requireCondition((string) ($objects['object_count'] ?? '') === '0', 'Initial migration requires no tables, views, routines, triggers or events visible to the testing account.');
    }

    private function assertMigrationHistory(PDO $pdo): void
    {
        $this->assertEnvironment();
        $this->assertDatabaseConfiguration(config('database.connections.mysql'));
        $this->assertIdentity($pdo);

        $statement = $pdo->query('SELECT migration FROM migrations');
        $this->requireCondition($statement !== false, 'The final migration history could not be read.');
        $migrations = $statement->fetchAll(PDO::FETCH_COLUMN);
        $statement->closeCursor();
        sort($migrations, SORT_STRING);

        $this->requireCondition(
            $migrations === self::MIGRATIONS,
            'Final migration history must contain each of the nine reviewed migrations exactly once, with no additional records.',
        );
    }

    /**
     * Native PDO keeps preflight reads outside Laravel query callbacks.
     *
     * @return array<string, mixed>
     */
    private function selectOne(PDO $pdo, string $query): array
    {
        $statement = $pdo->query($query);
        $this->requireCondition($statement !== false, 'A read-only preflight query failed.');
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        $statement->closeCursor();
        $this->requireCondition(is_array($row), 'A read-only preflight query returned no result.');

        return $row;
    }

    private function requireCondition(bool $condition, string $message): void
    {
        if (! $condition) {
            $this->error($message);

            throw new RuntimeException('Testing migration protection rejected the operation.');
        }
    }
}
