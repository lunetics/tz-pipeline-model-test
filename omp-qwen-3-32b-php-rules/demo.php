<?php

declare(strict_types=1);

// Demo: Ein Zeitstempel wird in Zone A entgegengenommen, durch die Pipeline
// geführt (validieren → umformen → prüfen → ausgeben) und in Zone B ausgegeben.

require __DIR__ . '/src/autoload.php';

use App\Timezone\Domain\Exception\PipelineException;
use App\Timezone\Domain\Model\ZoneName;
use App\Timezone\Pipeline\TimestampPipeline;

$pipeline = TimestampPipeline::withDefaultStages();

$berlin = ZoneName::fromString('Europe/Berlin');
$tokyo = ZoneName::fromString('Asia/Tokyo');
$utc = ZoneName::fromString('UTC');

$examples = [
    ['2026-10-25 14:30', $berlin, $utc, 'Normalfall: Umformen nach UTC'],
    ['2026-10-25 02:30', $berlin, $utc, 'DST-Doppelung: die frühere Instanz gewinnt'],
    ['2026-03-29 02:30', $berlin, $utc, 'DST-Lücke: nach vorn verschoben'],
    ['2026-10-25 23:30', $berlin, $tokyo, 'Datumsüberlauf: Mitternacht gekreuzt'],
];

foreach ($examples as [$raw, $from, $to, $note]) {
    printf("%-42s → %-46s (%s)\n", $raw . '  [' . $from . ']', $pipeline->run($raw, $from, $to), $note);
}

// Fehler werden an der Boundary sichtbar, nicht verschluckt.
foreach (['', 'kaputt'] as $bad) {
    try {
        $pipeline->run($bad, $berlin, $utc);
    } catch (PipelineException $e) {
        printf("%-42s → %s\n", var_export($bad, true), $e->getMessage());
    }
}
