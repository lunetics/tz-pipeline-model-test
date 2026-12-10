<?php

declare(strict_types=1);

// Prozesszone ist UTC (core/time Gebot 4); fachliche Zonen stehen immer im Ausdruck.
date_default_timezone_set('UTC');

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\Timezone\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
