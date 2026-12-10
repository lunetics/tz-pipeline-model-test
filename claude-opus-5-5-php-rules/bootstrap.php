<?php

declare(strict_types=1);

/*
 * Gemeinsamer Start für demo.php und tests.php: Prozesszone, Fehlerstrenge, Autoload.
 * Ohne Composer: ein PSR-4-Lader für den Namensraum App\ auf src/.
 */

// Prozesszone UTC (core/time Gebot 4); fachliche Zonen stehen ausschließlich im Ausdruck.
date_default_timezone_set('UTC');

// Warnungen und Notices werden zu Exceptions, damit kein Fehler still durchläuft.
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
