<?php

namespace App\Providers;

use Illuminate\Database\Connectors\MySqlConnector;
use PDO;
use RuntimeException;

final class VerifiedMySqlConnector extends MySqlConnector
{
    public function connect(array $config): PDO
    {
        // Keep test databases isolated from external/production servers.
        if (($config['isolated_testing'] ?? false) && (
            ($config['host'] ?? '') !== '127.0.0.1'
            || ! empty($config['unix_socket'])
            || ! empty($config['url'])
            || ! preg_match('/\Asanta_test_[a-z0-9_]+\z/', $config['database'] ?? '')
            || ! preg_match('/\Asanta_test_[a-z0-9_]+\z/', $config['username'] ?? '')
        )) {
            throw new RuntimeException(
                'MySQL tests require loopback and a dedicated santa_test_* database and user.'
            );
        }

        if ($config['require_tls'] ?? false) {
            $host = $config['host'] ?? null;

            if (! is_string($host) || trim($host) === '' || strtolower(trim($host)) === 'localhost'
                || ! empty($config['unix_socket'])) {
                throw new RuntimeException('MySQL TLS requires a TCP connection.');
            }

            $config['options'] ??= [];
            $ca = $config['options'][PDO::MYSQL_ATTR_SSL_CA] ?? null;

            if ($ca !== null && $ca !== '') {
                // Verify a trusted CA when one is explicitly configured.
                if (! is_string($ca) || ! is_readable($ca)) {
                    throw new RuntimeException('The configured MySQL CA file is not readable.');
                }

                $config['options'][PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
            } else {
                // Wasmer uses a private CA: allow encryption without chain
                // verification only when explicitly enabled in database.php.
                if (($config['options'][PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] ?? null) !== false) {
                    throw new RuntimeException(
                        'MySQL TLS without a CA must be explicitly configured.'
                    );
                }
            }

            // Request TLS before PDO connects (setting it afterwards is too late).
            $config['options'][PDO::MYSQL_ATTR_SSL_CIPHER] ??= 'DEFAULT';
        }

        $pdo = parent::connect($config);

        if ($config['require_tls'] ?? false) {
            $status = $pdo->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'")
                ->fetch(PDO::FETCH_ASSOC);

            if (! $status || empty($status['Value'])) {
                throw new RuntimeException('MySQL refused: PDO did not negotiate TLS.');
            }
        }

        return $pdo;
    }
}
