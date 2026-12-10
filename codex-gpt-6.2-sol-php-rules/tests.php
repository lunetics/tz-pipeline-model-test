<?php

declare(strict_types=1);

use App\TimeZone\Application\TimeZonePipeline;
use App\TimeZone\Domain\InvalidTimeInput;

require_once __DIR__ . '/bootstrap.php';

date_default_timezone_set('UTC');

function assertSame(string $expected, string $actual): void
{
    if ($actual !== $expected) {
        throw new RuntimeException(sprintf('Erwartet %s, erhalten %s.', var_export($expected, true), var_export($actual, true)));
    }
}

function assertInvalidInput(string $expectedMessage, Closure $run): void
{
    try {
        $run();
    } catch (InvalidTimeInput $error) {
        assertSame($expectedMessage, $error->getMessage());

        return;
    }

    throw new RuntimeException('Erwartete Eingabeexception ausgeblieben.');
}

$pipeline = new TimeZonePipeline();
$newBehaviorCases = [
    'Mitternacht mit Jahreswechsel in der Zielzone' => static function () use ($pipeline): void {
        assertSame(
            '2025-01-01 00:30:00 +01:00 [Europe/Berlin]',
            $pipeline->run('2024-12-31 23:30:00', 'UTC', 'Europe/Berlin'),
        );
    },
    'Quellzone vor und nach der Vorstellung' => static function () use ($pipeline): void {
        assertSame(
            '2024-03-31 00:59:59 +00:00 [UTC]',
            $pipeline->run('2024-03-31 01:59:59', 'Europe/Berlin', 'UTC'),
        );
        assertSame(
            '2024-03-31 01:00:00 +00:00 [UTC]',
            $pipeline->run('2024-03-31 03:00:00', 'Europe/Berlin', 'UTC'),
        );
    },
    'Rückstellung in der Zielzone ergibt zwei Offsets für dieselbe Uhrzeit' => static function () use ($pipeline): void {
        assertSame(
            '2024-10-27 02:30:00 +02:00 [Europe/Berlin]',
            $pipeline->run('2024-10-27 00:30:00', 'UTC', 'Europe/Berlin'),
        );
        assertSame(
            '2024-10-27 02:30:00 +01:00 [Europe/Berlin]',
            $pipeline->run('2024-10-27 01:30:00', 'UTC', 'Europe/Berlin'),
        );
    },
    'Zielzone mit halbstündigem Offset' => static function () use ($pipeline): void {
        assertSame(
            '2024-01-01 17:30:00 +05:30 [Asia/Kolkata]',
            $pipeline->run('2024-01-01 12:00:00', 'UTC', 'Asia/Kolkata'),
        );
    },
    'Historischer Offset mit Sekunden' => static function () use ($pipeline): void {
        assertSame(
            '1905-01-01 00:09:21 +00:09:21 [Europe/Paris]',
            $pipeline->run('1905-01-01 00:00:00', 'UTC', 'Europe/Paris'),
        );
    },
];

$invalidInputs = [
    'Leere Uhrzeit' => ['', 'UTC', 'Europe/Berlin', 'Die lokale Uhrzeit fehlt.'],
    'Uhrzeit aus Leerzeichen' => ['   ', 'UTC', 'Europe/Berlin', 'Die lokale Uhrzeit fehlt.'],
    'Ungültige Quellzone' => ['2024-01-01 12:00:00', 'Mars/Olympus', 'UTC', 'Ungültige Quellzone. Erwartet wird ein IANA-Zonenname wie Europe/Berlin.'],
    'Ungültige Zielzone' => ['2024-01-01 12:00:00', 'UTC', 'Mars/Olympus', 'Ungültige Zielzone. Erwartet wird ein IANA-Zonenname wie Europe/Berlin.'],
    'Leere Quellzone' => ['2024-01-01 12:00:00', '', 'UTC', 'Ungültige Quellzone. Erwartet wird ein IANA-Zonenname wie Europe/Berlin.'],
    'Offset statt Zonenname' => ['2024-01-01 12:00:00', '+01:00', 'UTC', 'Ungültige Quellzone. Erwartet wird ein IANA-Zonenname wie Europe/Berlin.'],
    'Unmögliches Datum' => ['2024-02-30 12:00:00', 'UTC', 'Europe/Berlin', 'Die lokale Uhrzeit enthält ein ungültiges Datum oder eine ungültige Uhrzeit.'],
    'Mitgelieferter Offset in der Uhrzeit' => ['2024-01-01 12:00:00+01:00', 'UTC', 'Europe/Berlin', 'Erwartetes Uhrzeitformat ist JJJJ-MM-TT HH:MM:SS.'],
    'DST-Lücke in der Quellzone' => ['2024-03-31 02:30:00', 'Europe/Berlin', 'UTC', 'Diese lokale Uhrzeit existiert in der Quellzone nicht.'],
    'DST-Überlappung in der Quellzone' => ['2024-10-27 02:30:00', 'Europe/Berlin', 'UTC', 'Diese lokale Uhrzeit kommt in der Quellzone mehrfach vor.'],
    'Halbstündige DST-Lücke in der Quellzone' => ['2024-10-06 02:15:00', 'Australia/Lord_Howe', 'UTC', 'Diese lokale Uhrzeit existiert in der Quellzone nicht.'],
];

foreach ($invalidInputs as $name => [$localTime, $sourceZone, $targetZone, $expectedMessage]) {
    $newBehaviorCases[$name] = static function () use ($pipeline, $localTime, $sourceZone, $targetZone, $expectedMessage): void {
        assertInvalidInput($expectedMessage, static fn (): string => $pipeline->run($localTime, $sourceZone, $targetZone));
    };
}

$failures = 0;
foreach ($newBehaviorCases as $name => $run) {
    try {
        $run();
        echo "OK $name\n";
    } catch (Throwable $error) {
        ++$failures;
        fwrite(STDERR, sprintf("FEHLER %s (%s) %s\n", $name, $error::class, $error->getMessage()));
    }
}

printf("%d Tests, %d Fehler.\n", count($newBehaviorCases), $failures);
exit($failures === 0 ? 0 : 1);
