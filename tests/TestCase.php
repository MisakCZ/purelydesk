<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        if (is_file(dirname(__DIR__).'/bootstrap/cache/config.php')) {
            throw new RuntimeException(testDatabaseSafetyMessage([
                'Laravel configuration cache exists at bootstrap/cache/config.php.',
            ]));
        }

        $app = parent::createApplication();
        $config = $app->make('config');
        $failures = [];

        if (! $app->environment('testing')) {
            $failures[] = sprintf('APP_ENV must be testing; loaded value is %s.', $app->environment());
        }

        $connection = (string) $config->get('database.default');

        if ($connection !== 'sqlite') {
            $failures[] = sprintf('The default database connection must be sqlite; loaded value is %s.', $connection ?: '(empty)');
        }

        $database = (string) $config->get("database.connections.{$connection}.database");

        if ($database !== ':memory:') {
            $failures[] = sprintf('The SQLite database must be exactly :memory:; loaded value is %s.', $database ?: '(empty)');
        }

        $databaseUrl = $config->get("database.connections.{$connection}.url");

        if ($databaseUrl !== null && $databaseUrl !== '') {
            $failures[] = 'The SQLite connection URL must be empty for tests.';
        }

        if ($failures !== []) {
            throw new RuntimeException(testDatabaseSafetyMessage($failures));
        }

        return $app;
    }
}
