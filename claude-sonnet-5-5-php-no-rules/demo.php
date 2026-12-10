<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use TzPipeline\{Pipeline, PipelineException};

$pipeline = Pipeline::standard();
$cases = [
    ['2026-07-01 12:00', 'Europe/Berlin', 'America/New_York'],
    ['2026-12-31 23:30', 'Europe/Berlin', 'Asia/Tokyo'],       // Mitternachtsüberlauf
    ['2026-03-29 01:30', 'Europe/Berlin', 'UTC'],              // vor Umstellung
    ['2026-03-29 02:30', 'Europe/Berlin', 'UTC'],              // Lücke → Fehler
    ['2026-10-25 02:30', 'Europe/Berlin', 'UTC'],              // mehrdeutig → Fehler
    ['2026-01-01 00:00', 'Mars/Olympus', 'UTC'],               // ungültige Zone
    ['', 'UTC', 'UTC'],                                        // leer
];
foreach ($cases as [$ts, $from, $to]) {
    try {
        echo $pipeline->convert($ts, $from, $to)->text, PHP_EOL;
    } catch (PipelineException $e) {
        echo 'FEHLER ', $e::class, ': ', $e->getMessage(), PHP_EOL;
    }
}
