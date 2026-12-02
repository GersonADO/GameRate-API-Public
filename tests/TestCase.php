<?php

namespace Tests;

use Dotenv\Exception\InvalidFileException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Foundation\Testing\CachedState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\WithCachedConfig;
use Illuminate\Foundation\Testing\WithCachedRoutes;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\PendingCommand;
use PDO;
use RuntimeException;
use Symfony\Component\Console\Input\ArgvInput;
use Throwable;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $basePath = dirname(__DIR__);

        if (! is_file($basePath.'/.env.testing') || ! is_readable($basePath.'/.env.testing') || is_link($basePath.'/.env.testing')) {
            throw new RuntimeException('Testing requires a readable .env.testing file without symbolic links.');
        }

        if (Env::get('APP_ENV') !== 'testing') {
            throw new RuntimeException('APP_ENV must be testing before Laravel starts.');
        }

        $input = new ArgvInput;

        if ($input->hasParameterOption('--env') && $input->getParameterOption('--env') !== 'testing') {
            throw new RuntimeException('An alternative --env is not allowed for tests.');
        }

        if ($input->hasParameterOption('--parallel') || Env::get('LARAVEL_PARALLEL_TESTING', false)
            || ! in_array(Env::get('TEST_TOKEN'), [null, false, ''], true)) {
            throw new RuntimeException('This testing environment only supports sequential execution.');
        }

        $app = require $basePath.'/bootstrap/app.php';

        $this->traitsUsedByTest = class_uses_recursive(static::class);

        if (isset($this->traitsUsedByTest[WithCachedConfig::class])) {
            throw new RuntimeException('WithCachedConfig is not allowed for these tests.');
        }

        $this->assertUncachedConfiguration($app);

        $app->instance(LoadEnvironmentVariables::class, new class extends LoadEnvironmentVariables
        {
            protected function writeErrorAndDie(InvalidFileException $e): never
            {
                throw new RuntimeException('The .env.testing file is invalid. Check its syntax privately.');
            }
        });

        $app->beforeBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $this->assertTestingEnvironment($app);
            $this->assertUncachedConfiguration($app);
        });

        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $this->assertTestingConfiguration($app);
            $this->isolateTestingStorage($app);

            if ($app->resolved('db')) {
                throw new RuntimeException('The database manager was resolved before testing protections were installed.');
            }

            $app->afterResolving('db', function (DatabaseManager $database) use ($app): void {
                $this->configureTestingConnections($app, $database);
            });
        });

        if (isset(CachedState::$cachedRoutes, $this->traitsUsedByTest[WithCachedRoutes::class])) {
            $app->booting(fn () => $this->markRoutesCached($app));
        }

        $app->make(Kernel::class)->bootstrap();

        $this->assertSafeTestingDatabase($app);
        $this->assertIsolatedTestingStorage($app);

        return $app;
    }

    protected function setUpTraits(): array
    {
        $this->assertSafeTestingDatabase($this->app);
        $this->assertIsolatedTestingStorage($this->app);

        return parent::setUpTraits();
    }

    /**
     * Database traits execute their Artisan commands immediately through this method.
     * A pending command retained by a test must not outlive changes to the database configuration.
     */
    public function artisan(mixed $command, mixed $parameters = []): PendingCommand|int
    {
        if (is_array($parameters) && ! in_array($parameters['--database'] ?? null, [null, 'mysql'], true)) {
            throw new RuntimeException('Test commands may only target the mysql testing connection.');
        }

        $this->assertSafeTestingDatabase($this->app);

        return parent::artisan($command, $parameters);
    }

    private function assertUncachedConfiguration(Application $app): void
    {
        foreach ([$app->bootstrapPath('cache/config.php'), $app->getCachedConfigPath()] as $path) {
            if (file_exists($path) || is_link($path)) {
                throw new RuntimeException('Configuration cache is not allowed, including custom APP_CONFIG_CACHE paths.');
            }
        }
    }

    private function assertTestingEnvironment(Application $app): void
    {
        $expectedFile = realpath(dirname(__DIR__).'/.env.testing');

        if ($expectedFile === false || Env::get('APP_ENV') !== 'testing' || $app->environmentFile() !== '.env.testing'
            || realpath($app->environmentFilePath()) !== $expectedFile) {
            throw new RuntimeException('Laravel must load .env.testing with APP_ENV=testing.');
        }
    }

    private function assertTestingConfiguration(Application $app): void
    {
        $this->assertTestingEnvironment($app);
        $this->assertUncachedConfiguration($app);

        if ($app->configurationIsCached()) {
            throw new RuntimeException('Laravel loaded cached configuration; testing has been stopped.');
        }

        if (! $app->environment('testing') || $app['config']->get('app.env') !== 'testing') {
            throw new RuntimeException('The effective Laravel environment must be testing.');
        }

        if ($app['config']->get('database.default') !== 'mysql') {
            throw new RuntimeException('The default testing connection must be mysql.');
        }

        $configuration = $app['config']->get('database.connections.mysql');

        if (! is_array($configuration)) {
            throw new RuntimeException('The mysql testing connection is missing.');
        }

        $this->assertDatabaseConfiguration($configuration);
    }

    /**
     * @param  array<string, mixed>  $configuration
     */
    private function assertDatabaseConfiguration(array $configuration): void
    {
        foreach ([
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'database' => 'gamerate_testing',
            'username' => 'gamerate_test_runner',
        ] as $key => $expected) {
            if (($configuration[$key] ?? null) !== $expected) {
                throw new RuntimeException('The testing database '.$key.' does not match the allowed value.');
            }
        }

        if (! in_array($configuration['port'] ?? null, [3306, '3306'], true)) {
            throw new RuntimeException('The testing MySQL port must be 3306.');
        }

        foreach (['url', 'unix_socket'] as $key) {
            if (! in_array($configuration[$key] ?? null, [null, ''], true)) {
                throw new RuntimeException('Testing does not allow a database '.$key.' override.');
            }
        }

        if (array_key_exists('read', $configuration) || array_key_exists('write', $configuration)) {
            throw new RuntimeException('Separate read/write database configurations are not allowed for testing.');
        }

        $options = $configuration['options'] ?? [];

        if (! is_array($options) || (defined('PDO::MYSQL_ATTR_INIT_COMMAND') && array_key_exists(PDO::MYSQL_ATTR_INIT_COMMAND, $options))) {
            throw new RuntimeException('Testing does not allow invalid PDO options or a custom initialization command.');
        }
    }

    /**
     * Guard standard named connections before DatabaseManager caches them.
     * Dynamic DB::build()/connectUsing() and arbitrary PDO instances are outside this guard.
     */
    private function configureTestingConnections(Application $app, DatabaseManager $database): void
    {
        $this->assertTestingConfiguration($app);

        if ($database->getConnections() !== []) {
            throw new RuntimeException('Testing requires a database manager without previously created connections.');
        }

        $blockedNames = array_unique([
            ...array_keys($app['config']->get('database.connections', [])),
            ...$database->supportedDrivers(),
        ]);

        foreach ($blockedNames as $name) {
            if ($name !== 'mysql') {
                $database->extend($name, static function (): never {
                    throw new RuntimeException('Only the configured mysql testing connection is allowed.');
                });
            }
        }

        $database->extend('mysql', function (array $configuration, string $name) use ($app): Connection {
            if ($name !== 'mysql') {
                throw new RuntimeException('Alternative MySQL connection names are not allowed for testing.');
            }

            $this->assertTestingConfiguration($app);
            $this->assertDatabaseConfiguration($configuration);

            $connection = $app['db.factory']->make($configuration, $name);

            $this->assertTestingConnection($connection);

            return $connection;
        });
    }

    private function assertSafeTestingDatabase(Application $app): void
    {
        $this->assertTestingConfiguration($app);
        $this->assertTestingConnection($app['db']->connection('mysql'));
    }

    /**
     * Native PDO bypasses Laravel's query callbacks, including lazy database refresh.
     */
    private function assertTestingConnection(Connection $connection): void
    {
        if ($connection->getNameWithReadWriteType() !== 'mysql') {
            throw new RuntimeException('Only the mysql testing connection is allowed.');
        }

        $this->assertDatabaseConfiguration($connection->getConfig());

        try {
            $connection->reconnectIfMissingConnection();

            $statement = $connection->getPdo()->query(
                'SELECT DATABASE() AS selected_database, CURRENT_USER() AS authenticated_account'
            );

            $identity = $statement === false ? false : $statement->fetch(PDO::FETCH_ASSOC);

            if ($statement !== false) {
                $statement->closeCursor();
            }
        } catch (Throwable) {
            throw new RuntimeException('The testing MySQL connection could not be verified. No fallback connection was attempted.');
        }

        if (! is_array($identity) || ($identity['selected_database'] ?? null) !== 'gamerate_testing') {
            throw new RuntimeException('The connected database must be exactly gamerate_testing.');
        }

        if (($identity['authenticated_account'] ?? null) !== 'gamerate_test_runner@127.0.0.1') {
            throw new RuntimeException('The authenticated MySQL account must be exactly gamerate_test_runner@127.0.0.1.');
        }
    }

    private function isolateTestingStorage(Application $app): void
    {
        $roots = $this->isolatedStorageRoots($app);

        foreach ($roots as $disk => $root) {
            if ($app['config']->get('filesystems.disks.'.$disk.'.driver') !== 'local') {
                throw new RuntimeException('The local and public testing disks must use the local driver.');
            }

            $app['config']->set('filesystems.disks.'.$disk.'.root', $root);
        }

        if ($app->resolved('filesystem')) {
            $app['filesystem']->forgetDisk(['local', 'public']);
        }

        $app->forgetInstance('filesystem.disk');
        $app->forgetInstance('filesystem.cloud');
        Storage::clearResolvedInstance('filesystem');
    }

    private function assertIsolatedTestingStorage(Application $app): void
    {
        foreach ($this->isolatedStorageRoots($app) as $disk => $root) {
            if ($app['config']->get('filesystems.disks.'.$disk.'.driver') !== 'local'
                || $app['config']->get('filesystems.disks.'.$disk.'.root') !== $root) {
                throw new RuntimeException('The local and public storage roots must remain isolated for testing.');
            }
        }
    }

    /**
     * @return array{local: string, public: string}
     */
    private function isolatedStorageRoots(Application $app): array
    {
        $basePath = realpath($app->basePath());

        if ($basePath === false || $this->normalizePath($app->storagePath()) !== $this->normalizePath($basePath.'/storage')) {
            throw new RuntimeException('Testing requires the project storage directory; alternative storage paths are not allowed.');
        }

        $roots = [
            'local' => $basePath.'/storage/framework/testing/disks/local',
            'public' => $basePath.'/storage/framework/testing/disks/public',
        ];

        foreach (array_keys($roots) as $disk) {
            $path = $basePath;

            foreach (['storage', 'framework', 'testing', 'disks', $disk] as $segment) {
                $path .= '/'.$segment;

                if (is_link($path)) {
                    throw new RuntimeException('Testing storage must not contain symbolic links.');
                }

                if (file_exists($path) && (! is_dir($path) || $this->normalizePath((string) realpath($path)) !== $this->normalizePath($path))) {
                    throw new RuntimeException('Testing storage must not redirect to another directory.');
                }
            }
        }

        return $roots;
    }

    private function normalizePath(string $path): string
    {
        $path = str_replace('\\', '/', rtrim($path, '/\\'));

        return PHP_OS_FAMILY === 'Windows' ? strtolower($path) : $path;
    }
}
