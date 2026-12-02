<?php

use Illuminate\Support\Env;
use Illuminate\Support\Facades\DB;

test('uses the isolated testing environment and the authorized MySQL account', function (): void {
    $projectPath = realpath(__DIR__.'/../..');
    $expectedEnvironmentFile = realpath($projectPath.'/.env.testing');

    expect($this->app->environment())->toBe('testing');
    expect(config('app.env'))->toBe('testing');
    expect($this->app->environmentFile())->toBe('.env.testing');
    expect($expectedEnvironmentFile)->not->toBeFalse();
    expect(realpath($this->app->environmentFilePath()))->toBe($expectedEnvironmentFile);
    expect($this->app->configurationIsCached())->toBeFalse();

    foreach ([$this->app->bootstrapPath('cache/config.php'), $this->app->getCachedConfigPath()] as $path) {
        expect(file_exists($path))->toBeFalse();
        expect(is_link($path))->toBeFalse();
    }

    expect(config('database.default'))->toBe('mysql');
    expect(config('database.connections.mysql.driver'))->toBe('mysql');
    expect(config('database.connections.mysql.host'))->toBe('127.0.0.1');
    expect(in_array(config('database.connections.mysql.port'), [3306, '3306'], true))
        ->toBeTrue('The MySQL port must be 3306.');
    expect(config('database.connections.mysql.database'))->toBe('gamerate_testing');
    expect(config('database.connections.mysql.username'))->toBe('gamerate_test_runner');

    expect(in_array(Env::get('DB_URL'), [null, ''], true))
        ->toBeTrue('DB_URL must be absent or empty.');
    expect(in_array(Env::get('DB_SOCKET'), [null, ''], true))
        ->toBeTrue('DB_SOCKET must be absent or empty.');
    expect(in_array(config('database.connections.mysql.url'), [null, ''], true))
        ->toBeTrue('The MySQL connection must not use a URL override.');
    expect(in_array(config('database.connections.mysql.unix_socket'), [null, ''], true))
        ->toBeTrue('The MySQL connection must not use a socket override.');

    expect(config('cache.default'))->toBe('array');
    expect(config('cache.stores.array.driver'))->toBe('array');
    expect(config('session.driver'))->toBe('array');
    expect(config('mail.default'))->toBe('array');
    expect(config('mail.mailers.array.transport'))->toBe('array');

    foreach (['local', 'public'] as $disk) {
        expect(config('filesystems.disks.'.$disk.'.driver'))->toBe('local');
        expect(config('filesystems.disks.'.$disk.'.root'))
            ->toBe($projectPath.'/storage/framework/testing/disks/'.$disk);
    }

    $identity = DB::connection('mysql')->selectOne(
        'SELECT DATABASE() AS selected_database, CURRENT_USER() AS authenticated_account',
        [],
        false,
    );

    expect($identity?->selected_database)->toBe('gamerate_testing');
    expect($identity?->authenticated_account)->toBe('gamerate_test_runner@127.0.0.1');
});
