<?php

declare(strict_types=1);

use Tests\TestDatabaseSafety;

require dirname(__DIR__).'/vendor/autoload.php';

try {
    TestDatabaseSafety::checkFiles(dirname(__DIR__));
    TestDatabaseSafety::checkEnvironment();
} catch (RuntimeException $exception) {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(86);
}
