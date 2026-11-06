<?php

// Executed by the same php/php package used to serve the release.
$extensions = ['ctype', 'curl', 'dom', 'fileinfo', 'filter', 'hash', 'mbstring', 'openssl', 'pcre', 'pdo', 'pdo_mysql', 'session', 'tokenizer', 'xml'];
$missing = array_filter($extensions, static fn (string $name): bool => ! extension_loaded($name));
if (PHP_VERSION_ID < 80300 || $missing !== []) {
    fwrite(STDERR, 'PHP '.PHP_VERSION.'; required extensions missing: '.implode(', ', $missing).PHP_EOL);
    exit(1);
}

echo 'PHP '.PHP_VERSION.'; required extensions loaded.'.PHP_EOL;
