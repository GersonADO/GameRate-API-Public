#!/bin/sh
set -eu

cd /var/www/html

export PORT="${PORT:-10000}"

# Validate environment values without booting Laravel or connecting to a DB.
# Errors identify the setting, never its secret value.
php <<'PHP'
<?php
function fail(string $message): never
{
    file_put_contents('php://stderr', "GameRate startup error: {$message}\n");
    exit(1);
}

$port = getenv('PORT');
if (! ctype_digit($port) || strlen($port) > 5 || (int) $port < 1 || (int) $port > 65535) {
    fail('PORT must be an integer between 1 and 65535.');
}

if (getenv('APP_ENV') !== 'production') {
    fail('APP_ENV must be production.');
}

if (! in_array(strtolower((string) getenv('APP_DEBUG')), ['false', '0'], true)) {
    fail('APP_DEBUG must be false.');
}

$appUrl = getenv('APP_URL');
if (! $appUrl || ! filter_var($appUrl, FILTER_VALIDATE_URL) || parse_url($appUrl, PHP_URL_SCHEME) !== 'https') {
    fail('APP_URL must be the public HTTPS URL.');
}

$key = (string) getenv('APP_KEY');
$decodedKey = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
if ($decodedKey === false || strlen($decodedKey) !== 32) {
    fail('APP_KEY is required and must contain a valid 32-byte Laravel encryption key.');
}

if (getenv('DB_CONNECTION') !== 'pgsql') {
    fail('DB_CONNECTION must be pgsql.');
}

$databaseUrl = parse_url((string) getenv('DB_URL'));
if (! is_array($databaseUrl)
    || ! in_array($databaseUrl['scheme'] ?? '', ['postgres', 'postgresql', 'pgsql'], true)
    || empty($databaseUrl['host'])
    || empty($databaseUrl['user'])
    || empty(trim($databaseUrl['path'] ?? '', '/'))) {
    fail('DB_URL must be a PostgreSQL URL with a host, user and database name.');
}
PHP

mkdir -p bootstrap/cache storage/app/private storage/app/public \
    storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs
chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache
ln -sfn /var/www/html/storage/app/public public/storage

apache2ctl -t

# Apply only pending PostgreSQL migrations, after validation and before Apache.
# set -e stops startup if Artisan exits unsuccessfully.
if [ "$APP_ENV" = 'production' ] && [ "$DB_CONNECTION" = 'pgsql' ]; then
    php artisan migrate --database=pgsql --force --no-interaction
fi

# Preserve the official PHP entrypoint and run Apache in the foreground.
# No seeders, config caching or key generation run here.
exec docker-php-entrypoint "$@"
