<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $driver = config('database.default');
        $settings = config("database.connections.$driver");
        $isolated = empty($settings['url']) && (
            ($driver === 'sqlite' && $settings['database'] === ':memory:')
            || ($driver === 'mysql' && $settings['host'] === '127.0.0.1'
                && empty($settings['unix_socket'])
                && preg_match('/\Asanta_test_[a-z0-9_]+\z/', $settings['database'])
                && preg_match('/\Asanta_test_[a-z0-9_]+\z/', $settings['username']))
        );
        if (! $app->environment('testing') || $app->configurationIsCached() || ! $isolated) {
            throw new RuntimeException('Tests require uncached testing configuration and an isolated test database.');
        }

        return $app;
    }
}
