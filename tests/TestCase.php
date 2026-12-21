<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        TestDatabaseSafety::checkFiles(dirname(__DIR__));
        TestDatabaseSafety::checkEnvironment();

        $app = require dirname(__DIR__).'/bootstrap/app.php';
        $this->traitsUsedByTest = class_uses_recursive(static::class);
        TestDatabaseSafety::guardBoot($app);
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }
}
