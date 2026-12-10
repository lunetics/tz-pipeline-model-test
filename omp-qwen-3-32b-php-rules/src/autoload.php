<?php

declare(strict_types=1);

// Entry point for demo.php and tests.php: PSR-4 autoloader for App\ → src/
// (no Composer in this facet) and process zone UTC — core/time rule 4:
// the domain zone lives in the expression, never as a process preset.

date_default_timezone_set('UTC');

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $path = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($path)) {
        require $path;
    }
});
