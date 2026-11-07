<?php

namespace Tests\Feature;

use App\Providers\VerifiedMySqlConnector;
use Illuminate\Support\Facades\DB;
use PDO;
use PDOException;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class DatabaseTransportTest extends TestCase
{
    public function test_tls_requires_an_explicit_trusted_ca_before_connecting(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('readable trusted CA');

        (new VerifiedMySqlConnector)->connect(['require_tls' => true, 'options' => []]);
    }

    public function test_testing_connection_rejects_remote_databases_before_connecting(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('dedicated santa_test_');

        (new VerifiedMySqlConnector)->connect([
            'isolated_testing' => true, 'host' => 'production.invalid',
            'database' => 'santa_test_example', 'username' => 'santa_test_example',
        ]);
    }

    public function test_testing_connection_rejects_a_privileged_user_before_connecting(): void
    {
        $this->expectException(RuntimeException::class);

        (new VerifiedMySqlConnector)->connect([
            'isolated_testing' => true, 'host' => '127.0.0.1',
            'database' => 'santa_test_example', 'username' => 'root',
        ]);
    }

    public function test_pdo_negotiates_tls_on_initial_connection_and_reconnection(): void
    {
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Requires MySQL with the test CA.');
        }
        $this->assertTrue(config('database.connections.mysql.require_tls'));
        $this->assertStringStartsWith('8.4.', DB::selectOne('SELECT VERSION() AS version')->version);
        $this->assertNotEmpty(DB::selectOne("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->Value);

        DB::disconnect();
        DB::reconnect();

        $this->assertNotEmpty(DB::selectOne("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->Value);
    }

    public function test_pdo_rejects_an_untrusted_certificate(): void
    {
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Requires MySQL with the test CA.');
        }
        $config = config('database.connections.mysql');
        $config['options'][PDO::MYSQL_ATTR_SSL_CA] = base_path('README.md');
        $config['require_tls'] = true;
        $this->expectException(PDOException::class);

        (new VerifiedMySqlConnector)->connect($config);
    }

    public function test_database_alias_and_production_tls_cannot_be_disabled_by_the_optional_flag(): void
    {
        $script = <<<'PHP'
            require 'vendor/autoload.php';
            new Illuminate\Foundation\Application(getcwd());
            $config = require 'config/database.php';
            echo json_encode([
                $config['connections']['mysql']['database'],
                $config['connections']['mysql']['require_tls'],
            ]);
            PHP;
        foreach ([
            ['wasmer_alias', 'wasmer_alias', 'production'],
            ['', 'legacy_name', 'production'],
            ['wasmer_alias', 'wasmer_alias', false],
        ] as [$alias, $expected, $appEnvironment]) {
            $process = new Process([PHP_BINARY, '-r', $script], base_path(), [
                'APP_ENV' => $appEnvironment, 'MYSQL_REQUIRE_TLS' => 'false',
                'DB_NAME' => $alias === '' ? false : $alias, 'DB_DATABASE' => 'legacy_name',
            ]);
            $process->mustRun();
            $this->assertSame([$expected, true], json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR));
        }
    }
}
