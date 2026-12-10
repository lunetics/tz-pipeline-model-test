<?php

declare(strict_types=1);

/*
 * Shared entry point for demo.php and tests.php.
 *
 * 1. Every PHP warning/notice/deprecation becomes an ErrorException – nothing is
 *    silently swallowed (e.g. a faulty date that PHP would otherwise only
 *    report as a warning).
 * 2. Minimal PSR-4 autoloader for the namespace TzPipeline\ → src/
 *    (no Composer allowed).
 */

set_error_handler(
    static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    },
);

spl_autoload_register(static function (string $class): void {
    $prefix = 'TzPipeline\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = __DIR__ . '/src/' . $relative . '.php';
    if (is_file($file)) {
        require $file;
    }
});
