<?php

declare(strict_types=1);

/*
 * Common start for demo.php and tests.php: process zone, error strictness, autoload.
 * Without Composer: a PSR-4 loader for the App\ namespace onto src/.
 */

// Process zone UTC (core/time rule 4); domain zones live exclusively in the output.
date_default_timezone_set('UTC');

// Warnings and notices become exceptions, so no error passes through silently.
set_error_handler(
    /** @throws ErrorException */ static function (int $severity, string $message, string $file, int $line): bool {
        if ((error_reporting() & $severity) === 0) {
            return false;
        }

        throw new ErrorException($message, 0, $severity, $file, $line);
    },
);

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $file =
        __DIR__ . '/src/' . str_replace(search: '\\', replace: '/', subject: substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
