<?php

declare(strict_types=1);

namespace Tests;

use Dotenv\Dotenv;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use RuntimeException;

final class TestDatabaseSafety
{
    private const MESSAGE = 'PurelyDesk tests were stopped to protect a non-test database.';

    private const ENVIRONMENT = [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => 'sqlite',
        'DB_DATABASE' => ':memory:',
        'DB_URL' => '',
    ];

    public static function checkFiles(string $root): void
    {
        $cache = $root.'/bootstrap/cache/config.php';
        clearstatcache(true, $cache);
        if (file_exists($cache) || is_link($cache)) {
            self::reject('A Laravel configuration cache exists. Use an isolated, uncached checkout.');
        }

        foreach (self::values('APP_CONFIG_CACHE') as $value) {
            if ($value !== '') {
                self::reject('APP_CONFIG_CACHE must be unset in the test process.');
            }
        }

        // Check both files regardless of precedence; parsing must not mutate
        // the process environment or print potentially sensitive file contents.
        foreach (['.env', '.env.testing'] as $name) {
            $path = $root.'/'.$name;
            if (! file_exists($path) && ! is_link($path)) {
                continue;
            }

            $contents = is_file($path) ? @file_get_contents($path) : false;
            if ($contents === false) {
                self::reject("Unable to read {$name} safely.");
            }

            try {
                $values = Dotenv::parse($contents);
            } catch (\Exception) {
                self::reject("Unable to parse {$name} safely.");
            }
            if (array_key_exists('APP_CONFIG_CACHE', $values)) {
                self::reject("APP_CONFIG_CACHE must not be defined in {$name}.");
            }
        }
    }

    public static function checkEnvironment(bool $initialize = false): void
    {
        foreach (self::ENVIRONMENT as $key => $expected) {
            $values = self::values($key);
            if ((! $initialize && $key !== 'DB_URL' && $values === []) ||
                array_filter($values, static fn (mixed $value): bool => $value !== $expected) !== []) {
                self::reject("{$key} must have the isolated test value.");
            }

            if ($initialize) {
                // Artisan boots Laravel before PHPUnit reads phpunit.xml.
                putenv($key.'='.$expected);
                $_SERVER[$key] = $_ENV[$key] = $expected;
            }
        }
    }

    public static function guardBoot(Application $app): void
    {
        $app->afterBootstrapping(LoadConfiguration::class, static function (Application $app): void {
            $config = $app->make('config');
            $url = $config->get('database.connections.sqlite.url');

            if (! $app->environment('testing') ||
                $config->get('database.default') !== 'sqlite' ||
                $config->get('database.connections.sqlite.driver') !== 'sqlite' ||
                $config->get('database.connections.sqlite.database') !== ':memory:' ||
                ($url !== null && $url !== '')) {
                self::reject('Loaded Laravel configuration must use the in-memory SQLite test database.');
            }
        });
    }

    public static function reject(string $reason): never
    {
        throw new RuntimeException(self::MESSAGE.PHP_EOL.'- '.$reason);
    }

    private static function values(string $key): array
    {
        return array_filter([$_SERVER[$key] ?? null, $_ENV[$key] ?? null, getenv($key), getenv($key, true)],
            static fn (mixed $value): bool => $value !== null && $value !== false);
    }
}
