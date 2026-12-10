<?php

declare(strict_types=1);

/**
 * Tests für die Zeitzonen-Pipeline — eigenes Mini-Test-Harness,
 * lauffähig mit "php tests.php" allein (keine Abhängigkeiten).
 *
 * Deckt ab: ungültige Zeitzone, DST-/Sommerzeit-Übergang (Lücke und
 * Überlappung, Nord- und Südhalbkugel), Datumsüberlauf an Mitternacht,
 * leere Eingabe — plus Stufe-für-Stufe-Prüfungen, Runner-Verhalten und
 * Ende-zu-Ende-Umformungen über die Fassade.
 */

require __DIR__ . '/src/autoload.php';

use TimePipeline\Dst\DstInspector;
use TimePipeline\Dst\WallClockOccurrence;
use TimePipeline\Exception\EmptyTimestampException;
use TimePipeline\Exception\InstantMismatchException;
use TimePipeline\Exception\InvalidFormatException;
use TimePipeline\Exception\InvalidStageInputException;
use TimePipeline\Exception\InvalidTimezoneException;
use TimePipeline\Exception\PipelineException;
use TimePipeline\Exception\ResultValidationException;
use TimePipeline\Exception\UnparseableTimestampException;
use TimePipeline\Stage;
use TimePipeline\Stage\FormattingStage;
use TimePipeline\Stage\ParseTimestampStage;
use TimePipeline\Stage\ResultValidationStage;
use TimePipeline\Stage\ZoneConversionStage;
use TimePipeline\StagePipeline;
use TimePipeline\TimestampPipeline;
use TimePipeline\ValueObject\ConversionResult;
use TimePipeline\ValueObject\Timestamp;
use TimePipeline\ValueObject\TimestampInput;
use TimePipeline\ValueObject\ValidatedConversion;

// ----------------------------------------------------------------------
// Mini-Test-Harness
// ----------------------------------------------------------------------

final class TestRunner
{
    private int $passed = 0;
    /** @var list<string> */
    private array $failures = [];

    public function section(string $name): void
    {
        echo "\n── {$name} ";
        echo str_repeat('─', max(3, 70 - mb_strlen($name)));
        echo "\n";
    }

    public function test(string $name, callable $body): void
    {
        try {
            $body($this);
            $this->passed++;
            echo "  ok   {$name}\n";
        } catch (Throwable $e) {
            $this->failures[] = $name . ' — ' . $e->getMessage();
            echo "  FAIL {$name}\n       " . $e->getMessage() . "\n";
        }
    }

    public function same(mixed $expected, mixed $actual, string $what = 'Wert'): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf(
                '%s: erwartet %s, erhalten %s',
                $what,
                self::show($expected),
                self::show($actual),
            ));
        }
    }

    public function throws(string $expectedClass, callable $body, string $what = ''): Throwable
    {
        try {
            $body();
        } catch (Throwable $e) {
            if (!$e instanceof $expectedClass) {
                throw new RuntimeException(sprintf(
                    '%sErwartet %s, erhalten %s: %s',
                    $what,
                    $expectedClass,
                    $e::class,
                    $e->getMessage(),
                ));
            }

            return $e;
        }

        throw new RuntimeException($what . 'Es wurde keine Exception geworfen (erwartet: ' . $expectedClass . ').');
    }

    public function summary(): int
    {
        $total = $this->passed + count($this->failures);
        echo "\n", str_repeat('═', 70), "\n";
        printf("%d/%d Tests bestanden\n", $this->passed, $total);
        foreach ($this->failures as $i => $failure) {
            printf("  Fehler %d: %s\n", $i + 1, $failure);
        }

        return $this->failures === [] ? 0 : 1;
    }

    private static function show(mixed $value): string
    {
        return match (true) {
            is_scalar($value) || $value === null => var_export($value, true),
            $value instanceof UnitEnum => $value::class . '(' . $value->value . ')',
            default => get_debug_type($value),
        };
    }
}

// ----------------------------------------------------------------------
// Kleine Hilfs-Stufen, um den StagePipeline-Runner zu testen
// ----------------------------------------------------------------------

final class AddTenStage implements Stage
{
    public function name(): string
    {
        return 'Addition';
    }

    public function validate(mixed $input): void
    {
        if (!is_int($input)) {
            throw InvalidStageInputException::forStage($this->name(), 'int', $input);
        }
    }

    public function apply(mixed $input): mixed
    {
        return $input + 10;
    }
}

final class TimesTenStage implements Stage
{
    public function name(): string
    {
        return 'Verzehnfachung';
    }

    public function validate(mixed $input): void
    {
        if (!is_int($input)) {
            throw InvalidStageInputException::forStage($this->name(), 'int', $input);
        }

        if ($input < 0) {
            throw new InvalidStageInputException(sprintf(
                'Stufe "%s" erwartet nicht-negative ints, erhalten %d.',
                $this->name(),
                $input,
            ));
        }
    }

    public function apply(mixed $input): mixed
    {
        return $input * 10;
    }
}

final class RecorderStage implements Stage
{
    /** @param list<string> $events */
    public function __construct(private array &$events)
    {
    }

    public function name(): string
    {
        return 'Recorder';
    }

    public function validate(mixed $input): void
    {
        $this->events[] = 'validate';
    }

    public function apply(mixed $input): mixed
    {
        $this->events[] = 'apply';

        return $input;
    }
}

function parsedTimestamp(string $raw, string $zone): Timestamp
{
    return (new ParseTimestampStage())->apply(new TimestampInput($raw, $zone));
}

// ----------------------------------------------------------------------
// Tests
// ----------------------------------------------------------------------

$t = new TestRunner();

$t->section('Stufe 1 — Eingabe-Validierung (ParseTimestampStage)');

$t->test('gültige Eingabe wird geparst und an der Quell-Zone gebunden', function (TestRunner $t): void {
    $result = (new ParseTimestampStage())->apply(new TimestampInput('2026-01-15 12:00:00', 'Europe/Berlin'));

    $t->same('2026-01-15 12:00:00', $result->wallClock(), 'Wanduhrzeit');
    $t->same('Europe/Berlin', $result->zoneName(), 'Zone');
    $t->same('2026-01-15 12:00:00', $result->originWallClock, 'Provenienz');
    $t->same(WallClockOccurrence::Unique, $result->occurrence, 'DST-Befund');
    $t->same(1768474800, $result->epoch(), 'UTC-Epoch (12:00 CET = 11:00 UTC)');
});

$t->test('leere Eingabe wirft EmptyTimestampException', function (TestRunner $t): void {
    $stage = new ParseTimestampStage();
    $t->throws(
        EmptyTimestampException::class,
        static fn (): mixed => $stage->validate(new TimestampInput('', 'Europe/Berlin')),
    );
});

$t->test('Eingabe nur aus Leerzeichen wirft EmptyTimestampException', function (TestRunner $t): void {
    $stage = new ParseTimestampStage();
    $t->throws(
        EmptyTimestampException::class,
        static fn (): mixed => $stage->validate(new TimestampInput('   ', 'Europe/Berlin')),
    );
});

$t->test('unbekannter Zonen-Name wirft InvalidTimezoneException (mit zoneName)', function (TestRunner $t): void {
    $stage = new ParseTimestampStage();
    $e = $t->throws(
        InvalidTimezoneException::class,
        static fn (): mixed => $stage->validate(new TimestampInput('2026-01-15 12:00:00', 'Berlin/Mitte')),
    );
    $t->same('Berlin/Mitte', $e->zoneName, 'zoneName');
    $t->same(true, $e instanceof PipelineException, 'Basisklasse');
});

$t->test('leerer Zonen-Name wirft InvalidTimezoneException', function (TestRunner $t): void {
    $stage = new ParseTimestampStage();
    $t->throws(
        InvalidTimezoneException::class,
        static fn (): mixed => $stage->validate(new TimestampInput('2026-01-15 12:00:00', '')),
    );
});

$t->test('unparsbarer Zeit-String wirft UnparseableTimestampException', function (TestRunner $t): void {
    $stage = new ParseTimestampStage();
    $e = $t->throws(
        UnparseableTimestampException::class,
        static fn (): mixed => $stage->validate(new TimestampInput('kein Datum', 'Europe/Berlin')),
    );
    $t->same('kein Datum', $e->rawTimestamp, 'rawTimestamp');
});

$t->test('Datumsüberlauf 2026-02-30 wird abgelehnt, nicht normalisiert', function (TestRunner $t): void {
    $stage = new ParseTimestampStage();
    $e = $t->throws(
        UnparseableTimestampException::class,
        static fn (): mixed => $stage->validate(new TimestampInput('2026-02-30 12:00:00', 'Europe/Berlin')),
    );
    $t->same('2026-02-30 12:00:00', $e->rawTimestamp, 'rawTimestamp');
});

$t->test('Stunde 25 wird abgelehnt, nicht normalisiert', function (TestRunner $t): void {
    $stage = new ParseTimestampStage();
    $t->throws(
        UnparseableTimestampException::class,
        static fn (): mixed => $stage->validate(new TimestampInput('2026-01-01 25:00:00', 'Europe/Berlin')),
    );
});

$t->test('falscher Eingabetyp wirft InvalidStageInputException', function (TestRunner $t): void {
    $stage = new ParseTimestampStage();
    $e = $t->throws(
        InvalidStageInputException::class,
        static fn (): mixed => $stage->validate('2026-01-15 12:00:00'),
    );
    $t->same(true, str_contains($e->getMessage(), 'TimestampInput'), 'Nennt den erwarteten Typ');
});

$t->test('DST-Lücke: Nonexistent-Befund, aufgelöste Uhrzeit 03:30', function (TestRunner $t): void {
    $result = (new ParseTimestampStage())->apply(new TimestampInput('2026-03-29 02:30:00', 'Europe/Berlin'));

    $t->same(WallClockOccurrence::Nonexistent, $result->occurrence, 'DST-Befund');
    $t->same('2026-03-29 03:30:00', $result->wallClock(), 'aufgelöste Uhrzeit');
    $t->same('2026-03-29 02:30:00', $result->originWallClock, 'Original bleibt erhalten');
    $t->same(1774747800, $result->epoch(), 'UTC-Epoch der Auflösung');
});

$t->test('DST-Überlappung: Ambiguous-Befund, PHP wählt den Zeitpunkt mit Standard-Offset', function (TestRunner $t): void {
    $result = (new ParseTimestampStage())->apply(new TimestampInput('2026-10-25 02:30:00', 'Europe/Berlin'));

    $t->same(WallClockOccurrence::Ambiguous, $result->occurrence, 'DST-Befund');
    $t->same('2026-10-25 02:30:00', $result->wallClock(), 'Wanduhrzeit bleibt gleich');
    $t->same(1792891800, $result->epoch(), 'UTC-Epoch (zweites Vorkommen, CET)');
    $t->same('+01:00 (CET)', $result->format('P (T)'), 'Offset nach PHP-Wahl');
});

$t->test('benutzerdefiniertes Eingabe-Format wird respektiert', function (TestRunner $t): void {
    $result = (new ParseTimestampStage('Y/m/d H:i:s'))->apply(new TimestampInput('2026/01/15 12:00:00', 'Europe/Berlin'));

    $t->same('2026-01-15 12:00:00', $result->wallClock(), 'Wanduhrzeit');
    $t->same('2026/01/15 12:00:00', $result->originWallClock, 'Provenienz');
});

$t->section('Stufe 2 — Zeitzonen-Umformung (ZoneConversionStage)');

$t->test('Umformung Berlin→UTC verschiebt die Uhrzeit, bewahrt den Zeitpunkt', function (TestRunner $t): void {
    $source = parsedTimestamp('2026-01-15 12:00:00', 'Europe/Berlin');
    $result = (new ZoneConversionStage('UTC'))->apply($source);

    $t->same($source, $result->source, 'Quelle bleibt identisch');
    $t->same('UTC', $result->targetZoneName, 'Ziel-Zonen-Name');
    $t->same('UTC', $result->converted->zoneName(), 'umgeformte Zone');
    $t->same('2026-01-15 11:00:00', $result->converted->wallClock(), 'verschobene Uhrzeit');
    $t->same($source->epoch(), $result->converted->epoch(), 'Epoch unverändert');
});

$t->test('ungültige Ziel-Zone wirft InvalidTimezoneException im Konstruktor', function (TestRunner $t): void {
    $e = $t->throws(
        InvalidTimezoneException::class,
        static fn (): ZoneConversionStage => new ZoneConversionStage('Mars/Olympus_Mons'),
    );
    $t->same('Mars/Olympus_Mons', $e->zoneName, 'zoneName');
});

$t->test('falscher Eingabetyp wirft InvalidStageInputException', function (TestRunner $t): void {
    $stage = new ZoneConversionStage('UTC');
    $t->throws(InvalidStageInputException::class, static fn (): mixed => $stage->validate('kein Timestamp'));
    $t->throws(InvalidStageInputException::class, static fn (): mixed => $stage->apply(new stdClass()));
});

$t->test('Umformung in dieselbe Zone ist ein erlaubter No-Op', function (TestRunner $t): void {
    $source = parsedTimestamp('2026-07-15 12:00:00', 'Europe/Berlin');
    $result = (new ZoneConversionStage('Europe/Berlin'))->apply($source);

    $t->same($source->epoch(), $result->converted->epoch(), 'Epoch');
    $t->same($source->wallClock(), $result->converted->wallClock(), 'Wanduhrzeit');
    $t->same('Europe/Berlin', $result->targetZoneName, 'Ziel-Zone');
});

$t->test('umgeformter Zeitstempel trägt keine Quell-Provenienz mehr', function (TestRunner $t): void {
    $source = parsedTimestamp('2026-03-29 02:30:00', 'Europe/Berlin'); // Lücke!
    $converted = (new ZoneConversionStage('Asia/Tokyo'))->apply($source)->converted;

    $t->same(null, $converted->originWallClock, 'originWallClock');
    $t->same(WallClockOccurrence::Unique, $converted->occurrence, 'occurrence');
});

$t->section('Stufe 3 — Ergebnis-Prüfung (ResultValidationStage)');

$t->test('geprüfte Umformung trägt Zeitpunkt, Zonen und DST-Befund', function (TestRunner $t): void {
    $source = parsedTimestamp('2026-03-29 02:30:00', 'Europe/Berlin');
    $conversion = (new ZoneConversionStage('Asia/Tokyo'))->apply($source);
    $validated = (new ResultValidationStage())->apply($conversion);

    $t->same(ValidatedConversion::class, $validated::class, 'Typ');
    $t->same(1774747800, $validated->instant, 'Instant');
    $t->same('Europe/Berlin', $validated->sourceZoneName, 'Quell-Zone');
    $t->same('Asia/Tokyo', $validated->targetZoneName, 'Ziel-Zone');
    $t->same(WallClockOccurrence::Nonexistent, $validated->occurrence, 'Befund vererbt');
    $t->same('Asia/Tokyo', $validated->converted->zoneName(), 'Zone des Ergebnisses');
});

$t->test('Epochen-Abweichung wirft InstantMismatchException', function (TestRunner $t): void {
    $source = new Timestamp(new DateTimeImmutable('2026-01-15 12:00:00', new DateTimeZone('Europe/Berlin')));
    $broken = new Timestamp(new DateTimeImmutable('2026-01-15 12:00:00', new DateTimeZone('UTC')));

    $t->throws(
        InstantMismatchException::class,
        static fn (): mixed => (new ResultValidationStage())->validate(new ConversionResult($source, $broken, 'UTC')),
    );
});

$t->test('falsche Ziel-Zone wirft ResultValidationException', function (TestRunner $t): void {
    $source = parsedTimestamp('2026-01-15 12:00:00', 'Europe/Berlin'); // 11:00 UTC
    // Gleicher Zeitpunkt, aber in anderer Zone dargestellt als gemeldet:
    $misplaced = new Timestamp(new DateTimeImmutable('2026-01-15 11:00:00', new DateTimeZone('UTC')));

    $e = $t->throws(
        ResultValidationException::class,
        static fn (): mixed => (new ResultValidationStage())->validate(new ConversionResult($source, $misplaced, 'America/New_York')),
    );
    $t->same(false, $e instanceof InstantMismatchException, 'nicht die Epochen-Klausel');
    $t->same(true, str_contains($e->getMessage(), 'America/New_York'), 'nennt beide Zonen');
});

$t->test('falscher Eingabetyp wirft InvalidStageInputException', function (TestRunner $t): void {
    $stage = new ResultValidationStage();
    $t->throws(InvalidStageInputException::class, static fn (): mixed => $stage->validate(new stdClass()));
    $t->throws(InvalidStageInputException::class, static fn (): mixed => $stage->apply('kein ConversionResult'));
});

$t->section('Stufe 4 — Ausgabe-Formatierung (FormattingStage)');

$t->test('Report wird aus geprüfter Umformung gebaut', function (TestRunner $t): void {
    $source = parsedTimestamp('2026-01-15 12:00:00', 'Europe/Berlin');
    $conversion = (new ZoneConversionStage('UTC'))->apply($source);
    $validated = (new ResultValidationStage())->apply($conversion);
    $report = (new FormattingStage('Y-m-d H:i:s T'))->apply($validated);

    $t->same('2026-01-15 11:00:00 UTC', $report->output, 'formatierter Output');
    $t->same('2026-01-15 12:00:00', $report->rawInput, 'rawInput');
    $t->same('Europe/Berlin', $report->sourceZoneName, 'Quell-Zone');
    $t->same('UTC', $report->targetZoneName, 'Ziel-Zone');
    $t->same('2026-01-15 12:00:00', $report->sourceWallClock, 'Quell-Uhrzeit');
    $t->same('2026-01-15 11:00:00', $report->targetWallClock, 'Ziel-Uhrzeit');
    $t->same('+01:00 (CET)', $report->sourceOffset, 'Quell-Offset');
    $t->same('+00:00 (UTC)', $report->targetOffset, 'Ziel-Offset');
    $t->same(1768474800, $report->instant, 'Instant');
    $t->same(WallClockOccurrence::Unique, $report->occurrence, 'DST-Befund');
    $t->same(false, $report->wasWallClockResolved(), 'keine Auflösung nötig');
});

$t->test('leeres Ausgabe-Format wirft InvalidFormatException', function (TestRunner $t): void {
    $t->throws(InvalidFormatException::class, static fn (): FormattingStage => new FormattingStage('   '));
});

$t->test('falscher Eingabetyp wirft InvalidStageInputException', function (TestRunner $t): void {
    $stage = new FormattingStage();
    $t->throws(InvalidStageInputException::class, static fn (): mixed => $stage->validate(new stdClass()));
});

$t->test('wallClockDelta(): Ziel-Uhrzeit 6 Std früher (invert)', function (TestRunner $t): void {
    $report = (new TimestampPipeline())->convertString('2026-01-15 12:00:00', 'Europe/Berlin', 'America/New_York');
    $delta = $report->wallClockDelta();

    $t->same(6, $delta->h, 'Stunden');
    $t->same(0, $delta->i, 'Minuten');
    $t->same(0, $delta->d, 'Tage');
    $t->same(1, $delta->invert, 'invert (Ziel liegt früher)');
});

$t->test('wasWallClockResolved(): bei DST-Lücke true', function (TestRunner $t): void {
    $report = (new TimestampPipeline())->convertString('2026-03-29 02:30:00', 'Europe/Berlin', 'Asia/Tokyo');

    $t->same(true, $report->wasWallClockResolved(), 'Auflösung erkannt');
    $t->same('2026-03-29 03:30:00', $report->sourceWallClock, 'aufgelöste Quell-Uhrzeit');
});

$t->section('StagePipeline — Runner');

$t->test('pipe() ist unveränderlich', function (TestRunner $t): void {
    $base = new StagePipeline();
    $extended = $base->pipe(new AddTenStage());

    $t->same(0, $base->count(), 'Basis-Pipeline unverändert');
    $t->same(1, $extended->count(), 'verlängerte Pipeline');
});

$t->test('Stufen laufen in Reihenfolge: (5 + 10) × 10 = 150', function (TestRunner $t): void {
    $pipeline = (new StagePipeline())->pipe(new AddTenStage())->pipe(new TimesTenStage());

    $t->same(150, $pipeline->run(5), 'Ergebnis');
});

$t->test('Validierung greift mitten in der Kette', function (TestRunner $t): void {
    $pipeline = (new StagePipeline())->pipe(new AddTenStage())->pipe(new TimesTenStage());

    $t->throws(InvalidStageInputException::class, static fn (): mixed => $pipeline->run(-15), 'run(-15): -5 nach Addition');
});

$t->test('leere Pipeline gibt die Eingabe unverändert zurück', function (TestRunner $t): void {
    $t->same('rohwert', (new StagePipeline())->run('rohwert'), 'Rückgabe');
});

$t->test('Runner ruft pro Stufe erst validate(), dann apply()', function (TestRunner $t): void {
    $events = [];
    $pipeline = (new StagePipeline())->pipe(new RecorderStage($events))->pipe(new RecorderStage($events));
    $pipeline->run('x');

    $t->same(['validate', 'apply', 'validate', 'apply'], $events, 'Reihenfolge pro Stufe');
});

$t->section('DstInspector — DST-Befunde');

$t->test('normale Winterzeit: Unique', function (TestRunner $t): void {
    $t->same(
        WallClockOccurrence::Unique,
        (new DstInspector())->classify('2026-01-15 12:00:00', new DateTimeZone('Europe/Berlin')),
        'Befund',
    );
});

$t->test('Berliner Frühlings-Lücke (2026-03-29): Nonexistent', function (TestRunner $t): void {
    $t->same(
        WallClockOccurrence::Nonexistent,
        (new DstInspector())->classify('2026-03-29 02:30:00', new DateTimeZone('Europe/Berlin')),
        'Befund',
    );
});

$t->test('Berliner Herbst-Überlappung (2026-10-25): Ambiguous', function (TestRunner $t): void {
    $t->same(
        WallClockOccurrence::Ambiguous,
        (new DstInspector())->classify('2026-10-25 02:30:00', new DateTimeZone('Europe/Berlin')),
        'Befund',
    );
});

$t->test('Rand der Lücke: 01:59:59 und 03:00:00 sind Unique', function (TestRunner $t): void {
    $inspector = new DstInspector();
    $zone = new DateTimeZone('Europe/Berlin');

    $t->same(WallClockOccurrence::Unique, $inspector->classify('2026-03-29 01:59:59', $zone), 'vor der Lücke');
    $t->same(WallClockOccurrence::Unique, $inspector->classify('2026-03-29 03:00:00', $zone), 'nach der Lücke');
});

$t->test('Sydney (Südhalbkugel) Lücke 2026-10-04: Nonexistent', function (TestRunner $t): void {
    $t->same(
        WallClockOccurrence::Nonexistent,
        (new DstInspector())->classify('2026-10-04 02:30:00', new DateTimeZone('Australia/Sydney')),
        'Befund',
    );
});

$t->test('Sydney (Südhalbkugel) Überlappung 2026-04-05: Ambiguous', function (TestRunner $t): void {
    $t->same(
        WallClockOccurrence::Ambiguous,
        (new DstInspector())->classify('2026-04-05 02:30:00', new DateTimeZone('Australia/Sydney')),
        'Befund',
    );
});

$t->test('Zonen ohne DST (Asia/Tokyo, UTC): immer Unique', function (TestRunner $t): void {
    $inspector = new DstInspector();

    foreach (['Asia/Tokyo', 'UTC'] as $zoneName) {
        $t->same(
            WallClockOccurrence::Unique,
            $inspector->classify('2026-07-01 12:00:00', new DateTimeZone($zoneName)),
            $zoneName,
        );
    }
});

$t->section('TimestampPipeline — Ende-zu-Ende');

$t->test('Winter Berlin→New_York: exakter Output', function (TestRunner $t): void {
    $report = (new TimestampPipeline())->convertString('2026-01-15 12:00:00', 'Europe/Berlin', 'America/New_York');

    $t->same('2026-01-15 06:00:00 EST', $report->output, 'Output');
    $t->same('2026-01-15 06:00:00', $report->targetWallClock, 'Ziel-Uhrzeit');
    $t->same('-05:00 (EST)', $report->targetOffset, 'Ziel-Offset');
    $t->same(1768474800, $report->instant, 'Instant');
});

$t->test('Mitternacht: Berlin 00:30 → New_York gestriger 18:30', function (TestRunner $t): void {
    $report = (new TimestampPipeline())->convertString('2026-12-10 00:30:00', 'Europe/Berlin', 'America/New_York');

    $t->same('2026-12-09 18:30:00 EST', $report->output, 'Output (Vortag!)');
    $t->same('2026-12-09 18:30:00', $report->targetWallClock, 'Ziel-Uhrzeit (Vortag)');
    $t->same(WallClockOccurrence::Unique, $report->occurrence, 'DST-Befund');
    $t->same(false, $report->wasWallClockResolved(), 'keine DST-Auflösung');
});

$t->test('Mitternacht: Tokio 00:30 → Berlin gestriger 17:30', function (TestRunner $t): void {
    $report = (new TimestampPipeline())->convertString('2026-06-21 00:30:00', 'Asia/Tokyo', 'Europe/Berlin');

    $t->same('2026-06-20 17:30:00 CEST', $report->output, 'Output (Vortag!)');
    $t->same('2026-06-20 17:30:00', $report->targetWallClock, 'Ziel-Uhrzeit (Vortag)');
});

$t->test('DST-Lücke Ende-zu-Ende: Berlin 02:30 → Tokio 10:30 JST', function (TestRunner $t): void {
    $report = (new TimestampPipeline())->convertString('2026-03-29 02:30:00', 'Europe/Berlin', 'Asia/Tokyo');

    $t->same('2026-03-29 10:30:00 JST', $report->output, 'Output');
    $t->same(WallClockOccurrence::Nonexistent, $report->occurrence, 'DST-Befund');
    $t->same(true, $report->wasWallClockResolved(), 'Auflösung sichtbar');
    $t->same('2026-03-29 03:30:00', $report->sourceWallClock, 'aufgelöste Quell-Uhrzeit');
});

$t->test('DST-Überlappung Ende-zu-Ende: Berlin 02:30 → UTC 01:30', function (TestRunner $t): void {
    $report = (new TimestampPipeline())->convertString('2026-10-25 02:30:00', 'Europe/Berlin', 'UTC');

    $t->same('2026-10-25 01:30:00 UTC', $report->output, 'Output');
    $t->same(WallClockOccurrence::Ambiguous, $report->occurrence, 'DST-Befund');
    $t->same('+01:00 (CET)', $report->sourceOffset, 'PHP-Wahl: Standard-Offset');
});

$t->test('ungültige Zeitzone durch die Fassade', function (TestRunner $t): void {
    $e = $t->throws(
        InvalidTimezoneException::class,
        static fn (): mixed => (new TimestampPipeline())->convertString('2026-01-15 12:00:00', 'Europe/Berlin', 'Gotham'),
    );
    $t->same('Gotham', $e->zoneName, 'zoneName');
});

$t->test('leere Eingabe durch die Fassade', function (TestRunner $t): void {
    $t->throws(
        EmptyTimestampException::class,
        static fn (): mixed => (new TimestampPipeline())->convertString('   ', 'Europe/Berlin', 'UTC'),
    );
});

$t->test('Round-Trip A→B→A bewahrt Uhrzeit und Zeitpunkt', function (TestRunner $t): void {
    $pipeline = new TimestampPipeline();

    $hin = $pipeline->convertString('2026-07-15 12:00:00', 'Europe/Berlin', 'America/New_York');
    $t->same('2026-07-15 06:00:00 EDT', $hin->output, 'Hinrichtung');

    $zurueck = $pipeline->convertString($hin->targetWallClock, 'America/New_York', 'Europe/Berlin');
    $t->same('2026-07-15 12:00:00 CEST', $zurueck->output, 'Rückrichtung');
    $t->same($hin->instant, $zurueck->instant, 'Zeitpunkt');
});

$t->test('benutzerdefiniertes Ausgabe-Format', function (TestRunner $t): void {
    $pipeline = new TimestampPipeline(outputFormat: 'd.m.Y H:i');
    $report = $pipeline->convertString('2026-01-15 12:00:00', 'Europe/Berlin', 'America/New_York');

    $t->same('15.01.2026 06:00', $report->output, 'Output');
});

$t->test('benutzerdefiniertes Eingabe-Format Ende-zu-Ende', function (TestRunner $t): void {
    $pipeline = new TimestampPipeline(inputFormat: 'Y/m/d H:i:s');
    $report = $pipeline->convertString('2026/01/15 12:00:00', 'Europe/Berlin', 'UTC');

    $t->same('2026-01-15 11:00:00 UTC', $report->output, 'Output');
});

exit($t->summary());
