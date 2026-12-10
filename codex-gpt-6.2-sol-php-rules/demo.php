<?php

declare(strict_types=1);

use App\TimeZone\Application\TimeZonePipeline;
use App\TimeZone\Domain\InvalidTimeInput;

require_once __DIR__ . '/bootstrap.php';

date_default_timezone_set('UTC');

$arguments = array_slice($argv, 1);
if ($arguments === []) {
    $arguments = ['2024-12-31 23:30:00', 'UTC', 'Europe/Berlin'];
}

if (count($arguments) !== 3) {
    fwrite(STDERR, "Aufruf: php demo.php 'JJJJ-MM-TT HH:MM:SS' QUELLZONE ZIELZONE\n");
    exit(2);
}

try {
    $line = (new TimeZonePipeline())->run(...$arguments) . PHP_EOL;
} catch (InvalidTimeInput $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(2);
}

if (fwrite(STDOUT, $line) !== strlen($line)) {
    fwrite(STDERR, "Ausgabe fehlgeschlagen. Die Zeile konnte nicht vollständig geschrieben werden.\n");
    exit(1);
}
