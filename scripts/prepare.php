<?php

// Idempotent local preparation: never replace an existing environment or APP_KEY.
declare(strict_types=1);

chdir(dirname(__DIR__));
require 'vendor/autoload.php';

if (! file_exists('.env')) {
    copy('.env.example', '.env');
}
Dotenv\Dotenv::createImmutable(getcwd())->safeLoad();
$database = $_ENV['DB_DATABASE'] ?? getcwd().'/database/database.sqlite';
if ($database === ':memory:') {
    throw new RuntimeException('Use a persistent SQLite file for the application.');
}
$directory = realpath(dirname($database));
$public = str_replace('\\', '/', realpath('public'));
$resolved = str_replace('\\', '/', realpath($database) ?: ($directory ?: '').'/'.basename($database));
if (! $directory || str_starts_with(strtolower($resolved), strtolower($public).'/')) {
    throw new RuntimeException('SQLite must be in an existing directory outside public/.');
}
if (! file_exists($database)) {
    touch($database);
}
if (empty($_ENV['APP_KEY'])) {
    passthru(escapeshellarg(PHP_BINARY).' artisan key:generate --force', $exitCode);
    if ($exitCode !== 0) {
        exit($exitCode);
    }
}
echo "Environment and persistent SQLite file are ready.\n";
