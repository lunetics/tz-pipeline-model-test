<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use App\Timezone\Exception\AmbiguousLocalTimeException;
use App\Timezone\Exception\ConversionVerificationException;
use App\Timezone\Exception\EmptyInputException;
use App\Timezone\Exception\InvalidStageInputException;
use App\Timezone\Exception\InvalidTimeZoneException;
use App\Timezone\Exception\MalformedTimestampException;
use App\Timezone\Exception\NonExistentLocalTimeException;
use App\Timezone\Exception\OffsetMismatchException;
use App\Timezone\Exception\PipelineException;
use App\Timezone\Pipeline\Pipeline;
use App\Timezone\Pipeline\TimezonePipeline;
use App\Timezone\Stage\ConvertZoneStage;
use App\Timezone\Stage\RenderStage;
use App\Timezone\Stage\VerifyConversionStage;
use App\Timezone\Value\ConvertedInstant;
use App\Timezone\Value\ParsedRequest;
use App\Timezone\Value\RawRequest;
use App\Timezone\Value\RenderedOutput;
use App\Timezone\Value\VerifiedConversion;
use App\Timezone\Value\ZoneId;

// ---- Mini harness --------------------------------------------------------

final class TestRun
{
    /** @var list<string> */
    public static array $failures = [];
    public static int $passed = 0;
}

function test(string $name, callable $body): void
{
    try {
        $body();
        TestRun::$passed++;
        echo "  ok   $name\n";
    } catch (Throwable $e) {
        TestRun::$failures[] = $name;
        echo "  FAIL $name\n       ", $e::class, ': ', $e->getMessage(), "\n";
    }
}

function assertSameValue(mixed $expected, mixed $actual, string $what = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(sprintf('%s erwartet %s, erhalten %s', $what, var_export($expected, true), var_export($actual, true)));
    }
}

/** @param class-string<Throwable> $class */
function assertThrows(string $class, callable $body): Throwable
{
    try {
        $body();
    } catch (Throwable $e) {
        if (!$e instanceof $class) {
            throw new RuntimeException(sprintf('erwartet %s, geworfen %s: %s', $class, $e::class, $e->getMessage()));
        }

        return $e;
    }
    throw new RuntimeException(sprintf('erwartet %s, nichts geworfen', $class));
}

function run(string $timestamp, string $from, string $to): RenderedOutput
{
    return TimezonePipeline::create()->process(new RawRequest($timestamp, $from, $to));
}

function utc(string $timestamp): DateTimeImmutable
{
    return new DateTimeImmutable($timestamp, new DateTimeZone('UTC'));
}

// ---- Process zone (core/time rule 4) -------------------------------------

echo "Prozess\n";
test('Prozesszone ist UTC', fn () => assertSameValue('UTC', date_default_timezone_get()));

test('Ohne Offset deutet die Quellzone, nicht die Prozesszone', function (): void {
    assertSameValue('2026-06-15T18:00:00Z', run('2026-06-15 20:00:00', 'Europe/Berlin', 'UTC')->instantUtc);
    date_default_timezone_set('America/New_York');
    try {
        assertSameValue('2026-06-15T18:00:00Z', run('2026-06-15 20:00:00', 'Europe/Berlin', 'UTC')->instantUtc);
    } finally {
        date_default_timezone_set('UTC');
    }
});

// ---- Invalid time zone ---------------------------------------------------

echo "Ungültige Zeitzone\n";
foreach (['Mars/Olympus', '+02:00', 'EST', 'europe/berlin', 'Berlin'] as $badZone) {
    test("Quellzone \"$badZone\" wird abgewiesen", function () use ($badZone): void {
        $e = assertThrows(InvalidTimeZoneException::class, fn () => run('2026-06-15 09:00:00', $badZone, 'UTC'));
        assertSameValue($badZone, $e->given);
    });
    test("Zielzone \"$badZone\" wird abgewiesen", fn () => assertThrows(
        InvalidTimeZoneException::class,
        fn () => run('2026-06-15 09:00:00', 'UTC', $badZone),
    ));
}

// ---- Empty input ---------------------------------------------------------

echo "Leere Eingabe\n";
foreach ([
    'leerer Zeitstempel'      => ['', 'UTC', 'UTC', 'timestamp'],
    'nur Leerzeichen'         => ['   ', 'UTC', 'UTC', 'timestamp'],
    'leere Quellzone'         => ['2026-06-15 09:00:00', '', 'UTC', 'sourceZone'],
    'leere Zielzone'          => ['2026-06-15 09:00:00', 'UTC', ' ', 'targetZone'],
] as $label => [$ts, $from, $to, $field]) {
    test("$label → EmptyInputException($field)", function () use ($ts, $from, $to, $field): void {
        $e = assertThrows(EmptyInputException::class, fn () => run($ts, $from, $to));
        assertSameValue($field, $e->field);
    });
}

// ---- Timestamp format ----------------------------------------------------

echo "Zeitstempel-Format\n";
foreach (['kaputt', '2026-02-31 10:00:00', '2026-13-01 10:00:00', '2026-06-15', '2026-06-15 25:00:00', '2026-06-15 09:00:00 extra'] as $bad) {
    test("\"$bad\" ist nicht lesbar", fn () => assertThrows(MalformedTimestampException::class, fn () => run($bad, 'UTC', 'UTC')));
}

test('Offset passt zur Quellzone', function (): void {
    assertSameValue('2026-06-01T10:00:00Z', run('2026-06-01T12:00:00+02:00', 'Europe/Berlin', 'UTC')->instantUtc);
});
test('Z passt zu UTC', function (): void {
    assertSameValue('2026-06-01T12:00:00Z', run('2026-06-01T12:00:00Z', 'UTC', 'UTC')->instantUtc);
});
test('Offset, der nicht zur Quellzone passt, wird abgewiesen', fn () => assertThrows(
    OffsetMismatchException::class,
    fn () => run('2026-06-01T12:00:00+05:00', 'Europe/Berlin', 'UTC'),
));
test('Winter-Offset in Sommerzeit-Zeitpunkt wird abgewiesen', fn () => assertThrows(
    OffsetMismatchException::class,
    fn () => run('2026-07-01T12:00:00+01:00', 'Europe/Berlin', 'UTC'),
));

// ---- DST / summer time ---------------------------------------------------

echo "DST\n";
test('Vorstellung: 01:59:59 Berlin = 00:59:59Z', fn () => assertSameValue(
    '2026-03-29T00:59:59Z',
    run('2026-03-29 01:59:59', 'Europe/Berlin', 'UTC')->instantUtc,
));
test('Vorstellung: 03:00:00 Berlin = 01:00:00Z (eine Sekunde später auf der Uhr, 1 s auf der Zeitachse)', fn () => assertSameValue(
    '2026-03-29T01:00:00Z',
    run('2026-03-29 03:00:00', 'Europe/Berlin', 'UTC')->instantUtc,
));
test('DST gap 02:30 Berlin wird abgewiesen, nicht verschoben', function (): void {
    $e = assertThrows(NonExistentLocalTimeException::class, fn () => run('2026-03-29 02:30:00', 'Europe/Berlin', 'UTC'));
    assertSameValue('Europe/Berlin', $e->zone);
});
test('Rückstellung: 02:30 Berlin ist mehrdeutig (DST overlap) und wird abgewiesen', fn () => assertThrows(
    AmbiguousLocalTimeException::class,
    fn () => run('2026-10-25 02:30:00', 'Europe/Berlin', 'UTC'),
));
test('Rückstellung: Overlap mit Offset ist eindeutig (erste Instanz +02:00)', fn () => assertSameValue(
    '2026-10-25T00:30:00Z',
    run('2026-10-25T02:30:00+02:00', 'Europe/Berlin', 'UTC')->instantUtc,
));
test('Rückstellung: Overlap mit Offset ist eindeutig (zweite Instanz +01:00)', fn () => assertSameValue(
    '2026-10-25T01:30:00Z',
    run('2026-10-25T02:30:00+01:00', 'Europe/Berlin', 'UTC')->instantUtc,
));
test('Rückstellung: 01:59:59 und 03:00:00 sind eindeutig', function (): void {
    assertSameValue('2026-10-24T23:59:59Z', run('2026-10-25 01:59:59', 'Europe/Berlin', 'UTC')->instantUtc);
    assertSameValue('2026-10-25T02:00:00Z', run('2026-10-25 03:00:00', 'Europe/Berlin', 'UTC')->instantUtc);
});
test('Zielseite: UTC über die Vorstellung → Berlin springt von +01:00 auf +02:00', function (): void {
    assertSameValue('2026-03-29T01:59:59+01:00', run('2026-03-29 00:59:59', 'UTC', 'Europe/Berlin')->localTime);
    assertSameValue('2026-03-29T03:00:00+02:00', run('2026-03-29 01:00:00', 'UTC', 'Europe/Berlin')->localTime);
});
test('Zielseite: Rückstellung liefert 02:30 zweimal mit verschiedenem Offset', function (): void {
    assertSameValue('2026-10-25T02:30:00+02:00', run('2026-10-25 00:30:00', 'UTC', 'Europe/Berlin')->localTime);
    assertSameValue('2026-10-25T02:30:00+01:00', run('2026-10-25 01:30:00', 'UTC', 'Europe/Berlin')->localTime);
});
test('Tag mit 25 Stunden: Mitternacht bis Mitternacht Berlin, 2026-10-25', function (): void {
    $start = TimezonePipeline::create()->process(new RawRequest('2026-10-25 00:00:00', 'Europe/Berlin', 'UTC'));
    $end = TimezonePipeline::create()->process(new RawRequest('2026-10-26 00:00:00', 'Europe/Berlin', 'UTC'));
    assertSameValue(25 * 3600, utc($end->instantUtc)->getTimestamp() - utc($start->instantUtc)->getTimestamp());
});
test('Tag mit 23 Stunden: Berlin, 2026-03-29', function (): void {
    $start = run('2026-03-29 00:00:00', 'Europe/Berlin', 'UTC');
    $end = run('2026-03-30 00:00:00', 'Europe/Berlin', 'UTC');
    assertSameValue(23 * 3600, utc($end->instantUtc)->getTimestamp() - utc($start->instantUtc)->getTimestamp());
});
test('Halbstunden-DST: Lord Howe, gap 02:15 am 2026-10-04 wird abgewiesen', fn () => assertThrows(
    NonExistentLocalTimeException::class,
    fn () => run('2026-10-04 02:15:00', 'Australia/Lord_Howe', 'UTC'),
));
test('Halbstunden-DST: Lord Howe, Zeit nach der Umstellung ist lesbar', fn () => assertSameValue(
    '2026-10-03T15:30:00Z',
    run('2026-10-04 02:30:00', 'Australia/Lord_Howe', 'UTC')->instantUtc,
));
test('Tag ohne Mitternacht: Santiago 2026-09-06 00:30 existiert nicht', fn () => assertThrows(
    NonExistentLocalTimeException::class,
    fn () => run('2026-09-06 00:30:00', 'America/Santiago', 'UTC'),
));

// ---- Date overflow (midnight) --------------------------------------------

echo "Datumsüberlauf\n";
test('Jahreswechsel vorwärts: Berlin 2026-12-31 23:30 → Tokyo 2027-01-01 07:30', function (): void {
    $out = run('2026-12-31 23:30:00', 'Europe/Berlin', 'Asia/Tokyo');
    assertSameValue('2027-01-01T07:30:00+09:00', $out->localTime);
    assertSameValue(1, $out->dayShift);
});
test('Jahreswechsel rückwärts: Berlin 2026-01-01 00:30 → New York 2025-12-31 18:30', function (): void {
    $out = run('2026-01-01 00:30:00', 'Europe/Berlin', 'America/New_York');
    assertSameValue('2025-12-31T18:30:00-05:00', $out->localTime);
    assertSameValue(-1, $out->dayShift);
});
test('Mitternacht exakt: UTC 00:00 → New York ist der Vortag 19:00/20:00', function (): void {
    assertSameValue('2026-06-14T20:00:00-04:00', run('2026-06-15 00:00:00', 'UTC', 'America/New_York')->localTime);
});
test('Schaltjahr: 2028-02-28 23:30Z → Berlin 2028-02-29 00:30', function (): void {
    $out = run('2028-02-28 23:30:00', 'UTC', 'Europe/Berlin');
    assertSameValue('2028-02-29T00:30:00+01:00', $out->localTime);
    assertSameValue(1, $out->dayShift);
});
test('Kein Schaltjahr: 2027-02-28 23:30Z → Berlin 2027-03-01 00:30', function (): void {
    assertSameValue('2027-03-01T00:30:00+01:00', run('2027-02-28 23:30:00', 'UTC', 'Europe/Berlin')->localTime);
});
test('Gleicher Tag: dayShift 0', fn () => assertSameValue(0, run('2026-06-15 12:00:00', 'UTC', 'Europe/Berlin')->dayShift));
test('Zwei Tage Verschiebung: Pacific/Pago_Pago → Pacific/Kiritimati', function (): void {
    $out = run('2026-06-10 23:30:00', 'Pacific/Pago_Pago', 'Pacific/Kiritimati');
    assertSameValue('2026-06-12T00:30:00+14:00', $out->localTime);
    assertSameValue(2, $out->dayShift);
});
test('Jahrtausend-Rand: 9999-12-31 23:30 UTC → Tokyo (Jahr 10000) rechnet korrekt', fn () => assertSameValue(
    1,
    run('9999-12-31 23:30:00', 'UTC', 'Asia/Tokyo')->dayShift,
));

// ---- Output --------------------------------------------------------------

echo "Ausgabe\n";
test('Ausgabe nennt Ortszeit mit Offset, Zone und UTC mit Z', function (): void {
    $out = run('2026-06-15 09:00:00', 'Europe/Berlin', 'America/New_York');
    assertSameValue('2026-06-15T03:00:00-04:00', $out->localTime);
    assertSameValue('America/New_York', $out->zone);
    assertSameValue('2026-06-15T07:00:00Z', $out->instantUtc);
    assertSameValue('2026-06-15T03:00:00-04:00 [America/New_York] (UTC 2026-06-15T07:00:00Z, Tagesverschiebung +0)', $out->toText());
});
test('Zielzone UTC: Ausgabe-Offset +00:00, instant mit Z', function (): void {
    $out = run('2026-06-15T12:00:00Z', 'UTC', 'UTC');
    assertSameValue('2026-06-15T12:00:00+00:00', $out->localTime);
    assertSameValue('2026-06-15T12:00:00Z', $out->instantUtc);
});

// ---- Stages individually: input validation -------------------------------

echo "Stufen\n";
test('ConvertZoneStage lehnt einen instant mit festem Offset statt Zone ab', function (): void {
    $fixed = new DateTimeImmutable('2026-06-15T12:00:00+02:00');
    $input = new ParsedRequest($fixed, ZoneId::fromString('Europe/Berlin', 'sourceZone'), ZoneId::fromString('UTC', 'targetZone'));
    assertThrows(InvalidStageInputException::class, fn () => (new ConvertZoneStage())($input));
});
test('ConvertZoneStage formt um und erhält den instant', function (): void {
    $berlin = ZoneId::fromString('Europe/Berlin', 'sourceZone');
    $utc = ZoneId::fromString('UTC', 'targetZone');
    $instant = new DateTimeImmutable('2026-06-15 12:00:00', $berlin->toDateTimeZone());
    $out = (new ConvertZoneStage())(new ParsedRequest($instant, $berlin, $utc));
    assertSameValue('2026-06-15T10:00:00+00:00', $out->target->format('c'));
    assertSameValue($instant->getTimestamp(), $out->target->getTimestamp());
});
test('VerifyConversionStage lehnt falsche Zielzone ab', function (): void {
    $instant = utc('2026-06-15 12:00:00');
    $input = new ConvertedInstant($instant, $instant, ZoneId::fromString('Europe/Berlin', 'targetZone'));
    assertThrows(InvalidStageInputException::class, fn () => (new VerifyConversionStage())($input));
});
test('VerifyConversionStage erkennt einen veränderten instant', function (): void {
    $berlin = ZoneId::fromString('Europe/Berlin', 'targetZone');
    $source = utc('2026-06-15 12:00:00');
    $tampered = $source->setTimezone($berlin->toDateTimeZone())->add(new DateInterval('PT1H'));
    assertThrows(ConversionVerificationException::class, fn () => (new VerifyConversionStage())(new ConvertedInstant($source, $tampered, $berlin)));
});
test('RenderStage lehnt unmögliche Tagesverschiebung ab', function (): void {
    $instant = utc('2026-06-15 12:00:00');
    $input = new VerifiedConversion($instant, $instant, ZoneId::fromString('UTC', 'targetZone'), 3);
    assertThrows(InvalidStageInputException::class, fn () => (new RenderStage())($input));
});
test('Alle Pipeline-Fehler teilen die Basis PipelineException', function (): void {
    foreach ([
        ['', 'UTC', 'UTC'], ['2026-06-15 09:00:00', 'Nope/Zone', 'UTC'], ['x', 'UTC', 'UTC'],
        ['2026-03-29 02:30:00', 'Europe/Berlin', 'UTC'], ['2026-10-25 02:30:00', 'Europe/Berlin', 'UTC'],
    ] as [$ts, $from, $to]) {
        assertThrows(PipelineException::class, fn () => run($ts, $from, $to));
    }
});

// ---- Pipeline ------------------------------------------------------------

echo "Pipeline\n";
test('Stufen laufen in der Reihenfolge ihrer Verkettung', function (): void {
    $log = [];
    $pipeline = Pipeline::from(function (string $s) use (&$log): string { $log[] = 'a'; return $s . 'a'; })
        ->then(function (string $s) use (&$log): string { $log[] = 'b'; return $s . 'b'; })
        ->then(function (string $s) use (&$log): string { $log[] = 'c'; return $s . 'c'; });
    assertSameValue('xabc', $pipeline->process('x'));
    assertSameValue(['a', 'b', 'c'], $log);
});
test('Pipeline ist unveränderlich: then() lässt die Ausgangskette unberührt', function (): void {
    $base = Pipeline::from(fn (string $s): string => $s . '1');
    $extended = $base->then(fn (string $s): string => $s . '2');
    assertSameValue('x1', $base->process('x'));
    assertSameValue('x12', $extended->process('x'));
});
test('Ein Fehler bricht die Kette ab; spätere Stufen laufen nicht', function (): void {
    $reached = false;
    $pipeline = Pipeline::from(fn (string $s): string => throw new EmptyInputException('x'))
        ->then(function (string $s) use (&$reached): string { $reached = true; return $s; });
    assertThrows(EmptyInputException::class, fn () => $pipeline->process('x'));
    assertSameValue(false, $reached);
});
test('Falscher Eingabetyp einer Stufe ist ein TypeError (Programmierfehler, kein PipelineException)', fn () => assertThrows(
    TypeError::class,
    fn () => TimezonePipeline::create()->process('nicht ein RawRequest'),
));

// ---- Result --------------------------------------------------------------

echo "\n", TestRun::$passed, ' bestanden, ', count(TestRun::$failures), " fehlgeschlagen\n";
exit(TestRun::$failures === [] ? 0 : 1);
