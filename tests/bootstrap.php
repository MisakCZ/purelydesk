<?php

declare(strict_types=1);

$projectRoot = dirname(__DIR__);

require $projectRoot.'/vendor/autoload.php';

if (! function_exists('testDatabaseSafetyMessage')) {
    /**
     * @param  list<string>  $failures
     */
    function testDatabaseSafetyMessage(array $failures): string
    {
        return implode(PHP_EOL, [
            'PurelyDesk tests were stopped to protect a non-test database.',
            ...array_map(static fn (string $failure): string => '- '.$failure, $failures),
            'Run `php artisan config:clear` and verify APP_ENV=testing, DB_CONNECTION=sqlite, and DB_DATABASE=:memory: before retrying.',
        ]);
    }
}

$configCache = $projectRoot.'/bootstrap/cache/config.php';

if (is_file($configCache)) {
    fwrite(STDERR, testDatabaseSafetyMessage([
        'Laravel configuration cache exists at bootstrap/cache/config.php.',
    ]).PHP_EOL);
    exit(86);
}

$environmentValue = static function (string $name): ?string {
    $value = $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name);

    return is_string($value) ? $value : null;
};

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

if ($failures !== []) {
    fwrite(STDERR, testDatabaseSafetyMessage($failures).PHP_EOL);
    exit(86);
}
