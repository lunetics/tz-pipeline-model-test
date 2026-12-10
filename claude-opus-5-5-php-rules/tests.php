<?php

declare(strict_types=1);

/*
 * Test-Einstieg: php tests.php
 * Eigenes Mini-Harness unter tests/Harness, ohne PHPUnit; Exit 0 nur, wenn jeder gefundene Test grün ist.
 */

require __DIR__ . '/bootstrap.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\Tests\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $file =
        __DIR__
        . '/tests/'
        . str_replace(search: '\\', replace: '/', subject: substr($class, strlen($prefix)))
        . '.php';
    if (is_file($file)) {
        require $file;
    }
});

use App\Tests\Harness\TestDiscovery;
use App\Tests\Harness\TestRunner;

exit((new TestRunner())->run(TestDiscovery::in(__DIR__ . '/tests', 'App\\Tests\\')));
