<?php

namespace App\Providers;

use Illuminate\Database\Connectors\MySqlConnector;
use PDO;
use Pdo\Mysql;
use RuntimeException;

final class VerifiedMySqlConnector extends MySqlConnector
{
    public function connect(array $config): PDO
    {
        if (($config['isolated_testing'] ?? false) && (
            ($config['host'] ?? '') !== '127.0.0.1' || ! empty($config['unix_socket'])
            || ! empty($config['url'])
            || ! preg_match('/\Asanta_test_[a-z0-9_]+\z/', $config['database'] ?? '')
            || ! preg_match('/\Asanta_test_[a-z0-9_]+\z/', $config['username'] ?? '')
        )) {
            throw new RuntimeException('MySQL tests require loopback and a dedicated santa_test_* database and user.');
        }

        if ($config['require_tls'] ?? false) {
            $caOption = PHP_VERSION_ID >= 80500 ? Mysql::ATTR_SSL_CA : PDO::MYSQL_ATTR_SSL_CA;
            $verifyOption = PHP_VERSION_ID >= 80500 ? Mysql::ATTR_SSL_VERIFY_SERVER_CERT : PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT;
            $ca = $config['options'][$caOption] ?? null;
            if (! is_string($ca) || ! is_readable($ca) || ! empty($config['unix_socket'])) {
                throw new RuntimeException('MySQL TLS requires a readable trusted CA and a TCP connection.');
            }
            $config['options'][$verifyOption] = true;
        }

        $pdo = parent::connect($config);
        if ($config['require_tls'] ?? false) {
            $status = $pdo->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->fetch(PDO::FETCH_ASSOC);
            if (empty($status['Value'])) {
                throw new RuntimeException('MySQL refused: PDO did not negotiate TLS.');
            }
        }

        return $pdo;
    }
}
