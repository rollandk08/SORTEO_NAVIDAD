<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require __DIR__.'/check-edge-runtime.php';
if (in_array('--runtime-only', $argv, true)) {
    exit(0);
}
require dirname(__DIR__).'/vendor/autoload.php';

try {
    $app = require dirname(__DIR__).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    $url = parse_url((string) config('app.url'));
    $key = (string) config('app.key');
    $pepper = (string) config('santa.invitation_pepper');
    if (! $app->isProduction() || config('app.debug') || ($url['scheme'] ?? '') !== 'https'
        || empty($url['host']) || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment'])
        || ! in_array($url['path'] ?? '', ['', '/'], true)
        || ! str_starts_with($key, 'base64:') || strlen((string) base64_decode(substr($key, 7), true)) !== 32
        || ! preg_match('/\A[a-f0-9]{64}\z/i', $pepper)
        || config('database.default') !== 'mysql' || config('session.driver') !== 'database'
        || ! config('session.secure') || ! config('session.encrypt') || config('cache.default') !== 'database'
        || ! is_file(public_path('build/manifest.json')) || is_file(public_path('hot'))) {
        throw new RuntimeException('Invalid production configuration or missing build assets.');
    }

    $database = DB::connection('mysql');
    $version = $database->selectOne('SELECT VERSION() AS version')->version;
    if (stripos($version, 'MariaDB') !== false || version_compare($version, '8.0.16', '<')) {
        throw new RuntimeException('MySQL 8.0.16+ is required for enforced CHECK constraints.');
    }
    if (empty($database->selectOne("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->Value)) {
        throw new RuntimeException('The MySQL connection did not negotiate TLS.');
    }
    $name = 'santa-release:'.substr(hash('sha256', $database->getDatabaseName()), 0, 40);
    if ((int) $database->selectOne('SELECT GET_LOCK(?, 30) AS acquired', [$name])->acquired !== 1) {
        throw new RuntimeException('Could not acquire the migration lock.');
    }
    try {
        $status = Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]);
        if ($status !== 0) {
            throw new RuntimeException('Migration command failed.');
        }
    } finally {
        $database->selectOne('SELECT RELEASE_LOCK(?)', [$name]);
    }
    echo "Schema ready.\n";
} catch (Throwable $failure) {
    // Never print SQL, bindings, credentials or a stack trace in release logs.
    fwrite(STDERR, 'Release blocked. Check runtime, secrets, database access and migration permissions ('.$failure::class.').'.PHP_EOL);
    exit(1);
}
