<?php

declare(strict_types=1);

$projectRoot = dirname(__DIR__);

if (! function_exists('testDatabaseSafetyMessage')) {
    /**
     * @param  list<string>  $failures
     */
    function testDatabaseSafetyMessage(array $failures): string
    {
        return implode(PHP_EOL, [
            'PurelyDesk tests were stopped to protect a non-test database.',
            ...array_map(static fn (string $failure): string => '- '.$failure, $failures),
            'Run `php artisan config:clear` with the standard cache path and verify APP_ENV=testing, DB_CONNECTION=sqlite, and DB_DATABASE=:memory: before retrying.',
        ]);
    }
}

$environmentValue = static function (string $name): ?string {
    $value = $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name);

    return is_string($value) ? $value : null;
};

// Laravel permits overriding the cache path. Keep tests on the standard path
// so an external cache cannot replace the isolated testing configuration.
$configCacheOverride = $environmentValue('APP_CONFIG_CACHE');

if ($configCacheOverride !== null && $configCacheOverride !== '') {
    fwrite(STDERR, testDatabaseSafetyMessage([
        'APP_CONFIG_CACHE must be unset for tests.',
    ]).PHP_EOL);
    exit(86);
}

// The Composer wrapper checks the cache path before invoking config:clear.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__
    && ($_SERVER['argv'][1] ?? null) === '--before-config-clear') {
    exit(0);
}

$configCache = $projectRoot.'/bootstrap/cache/config.php';

if (is_file($configCache)) {
    fwrite(STDERR, testDatabaseSafetyMessage([
        'Laravel configuration cache exists at bootstrap/cache/config.php.',
    ]).PHP_EOL);
    exit(86);
}

$expectedEnvironment = [
    'APP_ENV' => 'testing',
    'DB_CONNECTION' => 'sqlite',
    'DB_DATABASE' => ':memory:',
];
$failures = [];

foreach ($expectedEnvironment as $name => $expectedValue) {
    $actualValue = $environmentValue($name);

    if ($actualValue !== $expectedValue) {
        $failures[] = sprintf(
            '%s must be %s; process value is %s.',
            $name,
            $expectedValue,
            $actualValue ?? '(unset)',
        );
    }
}

$databaseUrl = $environmentValue('DB_URL');

if ($databaseUrl !== null && $databaseUrl !== '') {
    $failures[] = 'DB_URL must be empty for tests.';
}

if ($failures !== []) {
    fwrite(STDERR, testDatabaseSafetyMessage($failures).PHP_EOL);
    exit(86);
}

require $projectRoot.'/vendor/autoload.php';
