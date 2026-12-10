<?php

declare(strict_types=1);

// Einstieg für demo.php und tests.php: PSR-4-Autoloader für App\ → src/
// (kein Composer in dieser Facette) und Prozesszone UTC — core/time Gebot 4:
// die fachliche Zone steht im Ausdruck, nie als Prozess-Voreinstellung.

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
