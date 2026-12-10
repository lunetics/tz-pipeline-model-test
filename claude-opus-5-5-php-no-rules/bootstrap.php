<?php

declare(strict_types=1);

/*
 * Gemeinsamer Einstieg für demo.php und tests.php.
 *
 * 1. Jede PHP-Warnung/Notice/Deprecation wird zur ErrorException – nichts wird
 *    still verschluckt (z. B. ein fehlerhaftes Datum, das PHP sonst nur als
 *    Warnung meldet).
 * 2. Minimaler PSR-4-Autoloader für den Namespace TzPipeline\ → src/
 *    (kein Composer erlaubt).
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
