<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use App\Timezone\Exception\PipelineException;
use App\Timezone\Pipeline\TimezonePipeline;
use App\Timezone\Value\RawRequest;

$pipeline = TimezonePipeline::create();

$cases = [
    'Normalfall'                 => ['2026-06-15 09:00:00', 'Europe/Berlin', 'America/New_York'],
    'Datumsüberlauf vorwärts'    => ['2026-12-31 23:30:00', 'Europe/Berlin', 'Asia/Tokyo'],
    'Datumsüberlauf rückwärts'   => ['2026-01-01 00:30:00', 'Europe/Berlin', 'America/New_York'],
    'Offset-Eingabe'             => ['2026-03-29T01:59:59+01:00', 'Europe/Berlin', 'UTC'],
    'Nach der Vorstellung'       => ['2026-03-29T03:00:00', 'Europe/Berlin', 'UTC'],
    'DST gap (nicht existent)'   => ['2026-03-29 02:30:00', 'Europe/Berlin', 'UTC'],
    'DST overlap (mehrdeutig)'   => ['2026-10-25 02:30:00', 'Europe/Berlin', 'UTC'],
    'Ungültige Zone'             => ['2026-06-15 09:00:00', 'Mars/Olympus', 'UTC'],
    'Offset statt Zone'          => ['2026-06-15 09:00:00', '+02:00', 'UTC'],
    'Leere Eingabe'              => ['', 'Europe/Berlin', 'UTC'],
];

foreach ($cases as $label => [$timestamp, $source, $target]) {
    echo $label, ': ', $timestamp, ' ', $source, ' → ', $target, PHP_EOL;
    try {
        $output = $pipeline->process(new RawRequest($timestamp, $source, $target));
        echo '    OK     ', $output->toText(), PHP_EOL;
    } catch (PipelineException $e) {
        echo '    FEHLER ', $e::class, ': ', $e->getMessage(), PHP_EOL;
    }
}
