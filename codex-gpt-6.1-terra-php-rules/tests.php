<?php

declare(strict_types=1);

require __DIR__ . '/pipeline.php';

$tests = [];
$tests['Umrechnung und Anzeige'] = static function (): void {
    same('2026-03-28 20:30:00 -04:00 [America/New_York]', convertTimezone(new Request('2026-03-29T01:30:00+01:00', 'Europe/Berlin', 'America/New_York')));
};
$tests['Mitternacht und Jahreswechsel'] = static function (): void {
    same('2027-01-01 01:30:00 +09:00 [Asia/Tokyo]', convertTimezone(new Request('2026-12-31T16:30:00+00:00', 'UTC', 'Asia/Tokyo')));
};
$tests['DST Frühjahr: vor und nach dem Sprung'] = static function (): void {
    same('2026-03-29 00:30:00 +00:00 [UTC]', convertTimezone(new Request('2026-03-29T01:30:00+01:00', 'Europe/Berlin', 'UTC')));
    same('2026-03-29 01:30:00 +00:00 [UTC]', convertTimezone(new Request('2026-03-29T03:30:00+02:00', 'Europe/Berlin', 'UTC')));
};
$tests['DST Lücke abgewiesen'] = static function (): void {
    fails(static fn (): string => convertTimezone(new Request('2026-03-29T02:30:00+01:00', 'Europe/Berlin', 'UTC')), 'passen nicht');
};
$tests['DST Überlappung: beide Offsets'] = static function (): void {
    same('2026-10-25 00:30:00 +00:00 [UTC]', convertTimezone(new Request('2026-10-25T02:30:00+02:00', 'Europe/Berlin', 'UTC')));
    same('2026-10-25 01:30:00 +00:00 [UTC]', convertTimezone(new Request('2026-10-25T02:30:00+01:00', 'Europe/Berlin', 'UTC')));
};
$tests['Ungültige Zeitzonen'] = static function (): void {
    fails(static fn (): string => convertTimezone(new Request('2026-01-01T00:00:00+00:00', 'Nirgendwo', 'UTC')), 'IANA');
    fails(static fn (): string => convertTimezone(new Request('2026-01-01T00:00:00+00:00', 'UTC', '+01:00')), 'IANA');
};
$tests['Leere Eingaben'] = static function (): void {
    foreach ([new Request('', 'UTC', 'UTC'), new Request('2026-01-01T00:00:00+00:00', ' ', 'UTC'), new Request('2026-01-01T00:00:00+00:00', 'UTC', '')] as $request) {
        fails(static fn (): string => convertTimezone($request), 'erforderlich');
    }
};
$tests['Ungültiges Datum und fehlender Offset'] = static function (): void {
    foreach (['2026-02-30T12:00:00+00:00', '2026-01-01T12:00:00', '2026-01-01T12:00:00Z'] as $timestamp) {
        fails(static fn (): string => convertTimezone(new Request($timestamp, 'UTC', 'UTC')), 'Format');
    }
};
$tests['Stufen schützen ihre Eingaben'] = static function (): void {
    $utc = new DateTimeZone('UTC');
    $berlin = new DateTimeZone('Europe/Berlin');
    $instant = new DateTimeImmutable('2026-01-01T00:00:00+00:00');
    fails(static fn (): ConvertedTime => (new ConvertTime())->apply(new ValidatedTime($instant, $utc)), 'UTC');
    $invalid = new ConvertedTime($instant->setTimezone($utc), $instant->setTimezone($berlin), $utc);
    fails(static fn (): ConvertedTime => (new CheckResult())->apply($invalid), 'inkonsistent');
    fails(static fn (): string => (new FormatOutput())->apply($invalid), 'konsistentes');
};
$tests['Prozesszone UTC'] = static function (): void { same('UTC', date_default_timezone_get()); };

function same(string $expected, string $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException("Erwartet: $expected; erhalten: $actual");
    }
}

function fails(Closure $operation, string $message): void
{
    try {
        $operation();
    } catch (PipelineException $error) {
        if (!str_contains($error->getMessage(), $message)) {
            throw new RuntimeException('Falscher Fehler: ' . $error->getMessage());
        }
        return;
    }
    throw new RuntimeException('Erwartete PipelineException blieb aus.');
}

$failed = 0;
foreach ($tests as $name => $test) {
    try {
        $test();
        echo "OK: $name\n";
    } catch (Throwable $error) {
        ++$failed;
        fwrite(STDERR, "FEHLER: $name: {$error->getMessage()}\n");
    }
}
echo count($tests) . " Tests, $failed fehlgeschlagen.\n";
exit($failed === 0 ? 0 : 1);
