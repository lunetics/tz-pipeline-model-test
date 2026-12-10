<?php

declare(strict_types=1);

/*
 * Demo der Zeitzonen-Pipeline.
 *
 *   php demo.php
 *       Vorführung: ein Durchlauf Stufe für Stufe, danach typische Szenarien
 *       (inkl. erwarteter, sichtbar gemeldeter Fehler). Exit-Code 0.
 *
 *   php demo.php <Ortszeit> <Quellzone> <Zielzone> [reject|earlier|later]
 *       Einzelne Umrechnung, z. B.:
 *       php demo.php "2024-10-27 02:30" Europe/Berlin Asia/Tokyo earlier
 *       Exit-Code 0 = Erfolg, 1 = Pipeline-Fehler, 2 = falscher Aufruf.
 */

require __DIR__ . '/bootstrap.php';

use TzPipeline\Error\PipelineException;
use TzPipeline\Model\AmbiguityPolicy;
use TzPipeline\Model\ConversionRequest;
use TzPipeline\Stage\InputValidationStage;
use TzPipeline\Stage\OutputFormattingStage;
use TzPipeline\Stage\ResultVerificationStage;
use TzPipeline\Stage\StageId;
use TzPipeline\Stage\ZoneConversionStage;
use TzPipeline\TimezonePipeline;

/** Rechtsbündiges Auffüllen nach Zeichen (nicht Bytes) – ohne mbstring-Abhängigkeit. */
function padRight(string $text, int $width): string
{
    $characters = preg_match_all('/./u', $text);

    return $text . str_repeat(' ', max(0, $width - (int) $characters));
}

/** @param list<string> $args */
function runSingleConversion(array $args): int
{
    if (count($args) < 3 || count($args) > 4) {
        fwrite(STDERR, "Aufruf: php demo.php <Ortszeit> <Quellzone> <Zielzone> [reject|earlier|later]\n");

        return 2;
    }
    $policy = AmbiguityPolicy::tryFrom($args[3] ?? AmbiguityPolicy::Reject->value);
    if ($policy === null) {
        fwrite(STDERR, sprintf("Unbekannte Policy \"%s\" (erlaubt: reject, earlier, later).\n", $args[3]));

        return 2;
    }

    try {
        echo (new TimezonePipeline())->run(new ConversionRequest($args[0], $args[1], $args[2], $policy))->summary, "\n";

        return 0;
    } catch (PipelineException $e) {
        fwrite(STDERR, $e->describe() . "\n");

        return 1;
    }
}

/** Zeigt die Schritt-Kette, indem jede Stufe einzeln aufgerufen und ihr Zwischenergebnis ausgegeben wird. */
function showStepByStep(ConversionRequest $request): void
{
    printf("1) Schritt für Schritt: %s %s → %s\n", $request->localTime, $request->sourceZone, $request->targetZone);
    $step = static fn (StageId $id, string $text) => printf("   [%d/4] %s → %s\n", $id->position(), padRight($id->label(), 20), $text);

    $validated = (new InputValidationStage())->apply($request);
    $step(StageId::ValidateInput, sprintf(
        '%s (%s, %s)',
        $validated->sourceTime->format(DATE_ATOM),
        $validated->sourceTime->getTimezone()->getName(),
        $validated->localTimeKind->isAmbiguous() ? 'mehrdeutig' : 'eindeutig',
    ));

    $converted = (new ZoneConversionStage())->apply($validated);
    $step(StageId::ConvertZone, sprintf(
        '%s (%s), Tagesverschiebung %+d',
        $converted->targetTime->format(DATE_ATOM),
        $converted->targetTime->getTimezone()->getName(),
        $converted->dayShift,
    ));

    $verified = (new ResultVerificationStage())->apply($converted);
    $step(StageId::VerifyResult, sprintf(
        'ok – gleicher Zeitpunkt (Unix %d), Zielzone, Tagesverschiebung, Jahresbereich',
        $verified->targetTime->getTimestamp(),
    ));

    $report = (new OutputFormattingStage())->apply($verified);
    $step(StageId::FormatOutput, $report->summary);
    echo "\n";
}

/** @param array<string, ConversionRequest> $scenarios */
function showScenarios(array $scenarios): void
{
    echo "2) Szenarien über die komplette Pipeline\n";
    $pipeline = new TimezonePipeline();
    foreach ($scenarios as $title => $request) {
        try {
            $line = '✓ ' . $pipeline->run($request)->summary;
        } catch (PipelineException $e) {
            $line = '✗ ' . $e->describe();
        }
        printf("   %s\n     %s\n", $title, $line);
    }
}

function runShowcase(): int
{
    echo "Zeitzonen-Pipeline – Demo\n=========================\n\n";

    showStepByStep(new ConversionRequest('2024-12-31T23:30', 'Europe/Berlin', 'Asia/Tokyo'));

    showScenarios([
        'Gewöhnlich (New York → Berlin, beide Sommerzeit)' => new ConversionRequest('2024-07-04T09:00', 'America/New_York', 'Europe/Berlin'),
        'Mitternachtsüberlauf rückwärts (Tokio → Los Angeles)' => new ConversionRequest('2024-06-15 08:00', 'Asia/Tokyo', 'America/Los_Angeles'),
        'Zwei Kalendertage Sprung (Pago Pago → Kiritimati)' => new ConversionRequest('2024-06-15T23:30', 'Pacific/Pago_Pago', 'Pacific/Kiritimati'),
        'DST asynchron (EU Normalzeit, USA schon Sommerzeit)' => new ConversionRequest('2024-03-20T12:00', 'Europe/Berlin', 'America/New_York'),
        'DST-Lücke (02:30 existiert nicht)' => new ConversionRequest('2024-03-31T02:30', 'Europe/Berlin', 'UTC'),
        'DST-Rückstellung ohne Policy' => new ConversionRequest('2024-10-27T02:30', 'Europe/Berlin', 'UTC'),
        'DST-Rückstellung, Policy earlier' => new ConversionRequest('2024-10-27T02:30', 'Europe/Berlin', 'UTC', AmbiguityPolicy::Earlier),
        'DST-Rückstellung, Policy later' => new ConversionRequest('2024-10-27T02:30', 'Europe/Berlin', 'UTC', AmbiguityPolicy::Later),
        'Übersprungener Tag (Samoa, 30.12.2011)' => new ConversionRequest('2011-12-30T12:00', 'Pacific/Apia', 'UTC'),
        'Ungültige Zeitzone' => new ConversionRequest('2024-06-15T12:00', 'Europe/Berlin', 'Mars/Olympus_Mons'),
        'Zeitzone in falscher Schreibweise' => new ConversionRequest('2024-06-15T12:00', 'europe/berlin', 'UTC'),
        'Fester Offset statt Zone' => new ConversionRequest('2024-06-15T12:00', '+02:00', 'UTC'),
        'Leere Eingabe' => new ConversionRequest('', 'Europe/Berlin', 'UTC'),
        'Ungültiges Datum (30. Februar)' => new ConversionRequest('2024-02-30T12:00', 'Europe/Berlin', 'UTC'),
        'Offset im Zeitstempel' => new ConversionRequest('2024-06-15T12:00:00+02:00', 'Europe/Berlin', 'UTC'),
        'Datumsüberlauf über Jahr 9999' => new ConversionRequest('9999-12-31T23:00', 'Europe/Berlin', 'Pacific/Kiritimati'),
    ]);

    return 0;
}

$cliArgs = array_slice($argv, 1);
exit($cliArgs === [] ? runShowcase() : runSingleConversion($cliArgs));
