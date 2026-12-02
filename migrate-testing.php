<?php

use Dotenv\Exception\InvalidFileException;
use Illuminate\Contracts\Foundation\Application as ApplicationContract;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Support\Env;
use Symfony\Component\Console\Input\ArrayInput;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$stopWithSafeError = static function (string $message): never {
    fwrite(STDERR, $message.PHP_EOL);

    exit(1);
};

if (count($_SERVER['argv'] ?? []) !== 1) {
    $stopWithSafeError('The protected testing migration launcher does not accept arguments.');
}

define('LARAVEL_START', microtime(true));

try {
    foreach (['vendor/autoload.php', 'bootstrap/app.php'] as $file) {
        if (! is_file(__DIR__.'/'.$file) || ! is_readable(__DIR__.'/'.$file)) {
            $stopWithSafeError('The existing application bootstrap files are unavailable.');
        }
    }

    require __DIR__.'/vendor/autoload.php';

    if (! in_array(Env::get('APP_ENV'), [null, 'testing'], true)) {
        $stopWithSafeError('An inherited APP_ENV other than testing is not allowed.');
    }

    $app = require __DIR__.'/bootstrap/app.php';

    if (! ($app instanceof Application) || $app->hasBeenBootstrapped()) {
        $stopWithSafeError('The launcher requires an application that has not been bootstrapped.');
    }

    $app->instance('env', 'testing');

    $protectedLoader = new class($stopWithSafeError) extends LoadEnvironmentVariables
    {
        public function __construct(private Closure $stopWithSafeError) {}

        /**
         * Load only the selected file, without the parent's argument-based selection or error output.
         */
        public function bootstrap(ApplicationContract $app): void
        {
            $app->useEnvironmentPath(__DIR__);
            $app->loadEnvironmentFrom('.env.testing');
            $this->assertSelectedFile($app);
            $this->assertUncachedConfiguration($app);

            try {
                $this->createDotenv($app)->load();
            } catch (InvalidFileException) {
                ($this->stopWithSafeError)('The .env.testing file has invalid syntax. Review it privately.');
            } catch (Throwable) {
                ($this->stopWithSafeError)('The .env.testing file could not be loaded safely.');
            }

            $this->assertTestingEnvironment($app);
        }

        public function assertTestingEnvironment(ApplicationContract $app): void
        {
            $this->assertSelectedFile($app);
            $this->assertUncachedConfiguration($app);

            if (Env::get('APP_ENV') !== 'testing' || ! $app->environment('testing')) {
                ($this->stopWithSafeError)('APP_ENV and the effective environment must remain testing.');
            }
        }

        private function assertSelectedFile(ApplicationContract $app): void
        {
            $path = __DIR__.'/.env.testing';
            $expectedFile = realpath($path);

            if ($expectedFile === false || ! is_file($path) || ! is_readable($path) || is_link($path)
                || $app->environmentFile() !== '.env.testing'
                || realpath($app->environmentFilePath()) !== $expectedFile) {
                ($this->stopWithSafeError)('The readable project .env.testing file must be selected without symbolic links.');
            }
        }

        private function assertUncachedConfiguration(ApplicationContract $app): void
        {
            if ($app->configurationIsCached()) {
                ($this->stopWithSafeError)('Cached configuration is not allowed for testing migrations.');
            }

            foreach ([$app->bootstrapPath('cache/config.php'), $app->getCachedConfigPath()] as $path) {
                if (file_exists($path) || is_link($path)) {
                    ($this->stopWithSafeError)('Configuration cache files and symbolic links are not allowed.');
                }
            }
        }
    };

    $app->instance(LoadEnvironmentVariables::class, $protectedLoader);
    $app->beforeBootstrapping(LoadConfiguration::class, $protectedLoader->assertTestingEnvironment(...));
    $app->afterBootstrapping(LoadConfiguration::class, static function (Application $app) use ($protectedLoader, $stopWithSafeError): void {
        $protectedLoader->assertTestingEnvironment($app);

        if ($app['config']->get('app.env') !== 'testing') {
            $stopWithSafeError('The loaded application configuration must use the testing environment.');
        }
    });

    $input = new ArrayInput([
        'command' => 'testing:migrate-initial',
        '--env' => 'testing',
        '--no-interaction' => true,
    ]);
    $input->setInteractive(false);

    exit($app->handleCommand($input));
} catch (Throwable) {
    $stopWithSafeError('The protected testing migration launcher could not complete. Exception details were suppressed.');
}
