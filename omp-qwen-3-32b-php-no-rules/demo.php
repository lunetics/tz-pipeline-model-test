<?php

declare(strict_types=1);

/**
 * Demo für die Zeitzonen-Pipeline.
 *
 * Aufruf:  php demo.php
 *
 * Zeigt: reguläre Umformung, Datumsüberlauf an Mitternacht,
 * DST-Vorstellung und -Rückstellung, sichtbare Fehler — und die Kette
 * im expliziten (manuell verketteten) Aufbau.
 */

require __DIR__ . '/src/autoload.php';

use TimePipeline\Dst\WallClockOccurrence;
use TimePipeline\Exception\InvalidStageInputException;
use TimePipeline\Exception\PipelineException;
use TimePipeline\Stage\FormattingStage;
use TimePipeline\Stage\ParseTimestampStage;
use TimePipeline\Stage\ResultValidationStage;
use TimePipeline\Stage\ZoneConversionStage;
use TimePipeline\StagePipeline;
use TimePipeline\TimestampPipeline;
use TimePipeline\ValueObject\ConversionReport;
use TimePipeline\ValueObject\TimestampInput;

$pipeline = new TimestampPipeline();

echo "Zeitzonen-Pipeline — Demo\n";
echo "==========================\n";
echo "Kette (jede Stufe validiert ihre Eingabe, rechnet, gibt weiter):\n";
echo "  TimestampInput\n";
echo "    → ① ParseTimestampStage    Eingabe validieren + parsen\n";
echo "    → ② ZoneConversionStage    in die Ziel-Zone umformen\n";
echo "    → ③ ResultValidationStage  Ergebnis prüfen (Zeitpunkt, Zone, Round-Trip)\n";
echo "    → ④ FormattingStage        ausgeben (formatierter Report)\n";

function rule(): void
{
    echo "\n", str_repeat('─', 76), "\n";
}

function formatDelta(DateInterval $delta): string
{
    $parts = [];
    if ($delta->d > 0) {
        $parts[] = $delta->d . ' Tag' . ($delta->d > 1 ? 'e' : '');
    }
    if ($delta->h > 0) {
        $parts[] = $delta->h . ' Std';
    }
    if ($delta->i > 0) {
        $parts[] = $delta->i . ' Min';
    }
    if ($parts === []) {
        return 'keine (Uhrzeiten gleich)';
    }

    return $delta->invert === 1 ? implode(', ', $parts) . ' früher' : implode(', ', $parts) . ' später';
}

function showReport(ConversionReport $report): void
{
    printf("  Eingang:         %s  [%s]\n", $report->rawInput, $report->sourceZoneName);
    printf("  Zielzone:        %s\n", $report->targetZoneName);
    printf("  Ausgabe:         %s\n", $report->output);
    printf("  Uhrzeit-Diff:    %s\n", formatDelta($report->wallClockDelta()));
    printf("  Offsets:         Quelle %s → Ziel %s\n", $report->sourceOffset, $report->targetOffset);
    printf("  UTC-Epoch:       %d (bewahrt)\n", $report->instant);

    if ($report->occurrence === WallClockOccurrence::Nonexistent) {
        printf("  DST-Befund:      %s existiert in %s nicht (Uhr stellte vor).\n", $report->rawInput, $report->sourceZoneName);
        printf("            Aufgelöst auf: %s %s.\n", $report->sourceWallClock, $report->sourceOffset);
    } elseif ($report->occurrence === WallClockOccurrence::Ambiguous) {
        printf("  DST-Befund:      %s kommt in %s zweimal vor (Uhr stellte zurück).\n", $report->rawInput, $report->sourceZoneName);
        printf("            PHP hat aufgelöst auf: %s %s.\n", $report->sourceWallClock, $report->sourceOffset);
    } else {
        echo "  DST-Befund:      Uhrzeit kommt genau einmal vor.\n";
    }
}

rule();
echo "1) Reguläre Umformung (Winterzeit)\n";
showReport($pipeline->convertString('2026-01-15 12:00:00', 'Europe/Berlin', 'America/New_York'));

rule();
echo "2) Datumsüberlauf an Mitternacht\n";
showReport($pipeline->convertString('2026-12-10 00:30:00', 'Europe/Berlin', 'America/New_York'));
echo "\n";
showReport($pipeline->convertString('2026-06-21 00:30:00', 'Asia/Tokyo', 'Europe/Berlin'));

rule();
echo "3) DST-Vorstellung — die Uhrzeit existiert nicht (Sommerzeit-Anfang)\n";
showReport($pipeline->convertString('2026-03-29 02:30:00', 'Europe/Berlin', 'Asia/Tokyo'));

rule();
echo "4) DST-Rückstellung — die Uhrzeit kommt zweimal vor (Sommerzeit-Ende)\n";
showReport($pipeline->convertString('2026-10-25 02:30:00', 'Europe/Berlin', 'UTC'));

rule();
echo "5) Fehler werden sichtbar — kein stilles Schlucken\n";
$fehler = [
    ['Unbekannte Zeitzone', static fn (): ConversionReport => $pipeline->convertString('2026-01-15 12:00:00', 'Berlin/Mitte', 'America/New_York')],
    ['Leere Eingabe', static fn (): ConversionReport => $pipeline->convertString('', 'Europe/Berlin', 'America/New_York')],
    ['Datumsüberlauf', static fn (): ConversionReport => $pipeline->convertString('2026-02-30 12:00:00', 'Europe/Berlin', 'America/New_York')],
    ['Unparsbarer Wert', static fn (): ConversionReport => $pipeline->convertString('kein Datum', 'Europe/Berlin', 'America/New_York')],
];
foreach ($fehler as [$label, $aufruf]) {
    try {
        $aufruf();
        printf("  %-20s (überraschend kein Fehler)\n", $label);
    } catch (PipelineException $e) {
        printf("  %-20s %s: %s\n", $label, get_class($e), $e->getMessage());
    }
}

// Falscher Eingabetyp an einer einzelnen Stufe (ohne Fassade):
try {
    (new StagePipeline())->pipe(new ParseTimestampStage())->run('kein Value-Object');
    printf("  %-20s (überraschend kein Fehler)\n", 'Falscher Typ');
} catch (InvalidStageInputException $e) {
    printf("  %-20s %s: %s\n", 'Falscher Typ', get_class($e), $e->getMessage());
}

rule();
echo "6) Dieselbe Kette, explizit verkettet (ohne Fassade)\n";
$explizit = (new StagePipeline())
    ->pipe(new ParseTimestampStage())
    ->pipe(new ZoneConversionStage('America/New_York'))
    ->pipe(new ResultValidationStage())
    ->pipe(new FormattingStage('Y-m-d H:i:s T'));

/** @var ConversionReport $bericht */
$bericht = $explizit->run(new TimestampInput('2026-01-15 12:00:00', 'Europe/Berlin'));
showReport($bericht);
echo "\n  (identisch zu 1) — StagePipeline::pipe() verkettet die Stufen,\n";
echo "   run() wendet sie in dieser Reihenfolge an: validate() → apply().\n";
