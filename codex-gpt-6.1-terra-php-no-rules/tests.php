<?php
declare(strict_types=1);

require_once __DIR__ . '/timezone_pipeline.php';

$tests = [
    'ungültige Zeitzone' => static fn() => expectError(new TimeRequest('2024-01-01 12:00:00', 'Nirgendwo', 'UTC')),
    'leere Eingabe' => static fn() => expectError(new TimeRequest('', 'UTC', 'Europe/Berlin')),
    'leere Zielzone' => static fn() => expectError(new TimeRequest('2024-01-01 12:00:00', 'UTC', '')),
    'ungültiges Datum' => static fn() => expectError(new TimeRequest('2024-02-30 12:00:00', 'UTC', 'UTC')),
    'Sommerzeit davor' => static fn() => expect('2024-03-31 00:30:00 +00:00 [UTC]', new TimeRequest('2024-03-31 01:30:00', 'Europe/Berlin', 'UTC')),
    'Sommerzeit danach' => static fn() => expect('2024-03-31 01:30:00 +00:00 [UTC]', new TimeRequest('2024-03-31 03:30:00', 'Europe/Berlin', 'UTC')),
    'nicht existierende Ortszeit' => static fn() => expectError(new TimeRequest('2024-03-31 02:30:00', 'Europe/Berlin', 'UTC')),
    'mehrdeutige Ortszeit' => static fn() => expectError(new TimeRequest('2024-10-27 02:30:00', 'Europe/Berlin', 'UTC')),
    'Datumsüberlauf' => static fn() => expect('2024-01-02 01:30:00 +01:00 [Europe/Berlin]', new TimeRequest('2024-01-02 00:30:00', 'UTC', 'Europe/Berlin')),
    'vorheriger Tag' => static fn() => expect('2023-12-31 19:30:00 -05:00 [America/New_York]', new TimeRequest('2024-01-01 00:30:00', 'UTC', 'America/New_York')),
    'Prüfstufe lehnt falsche Zone ab' => static function (): void {
        $input = new ZonedTime(new DateTimeImmutable('2024-01-01 00:00:00', new DateTimeZone('UTC')), new DateTimeZone('Europe/Berlin'));
        try { (new VerifyResult())($input); } catch (PipelineException) { return; }
        throw new RuntimeException('Fehler erwartet');
    },
];

function expect(string $expected, TimeRequest $request): void
{
    $actual = convertTimezone($request);
    if ($actual !== $expected) {
        throw new RuntimeException("Erwartet: $expected; erhalten: $actual");
    }
}
function expectError(TimeRequest $request): void
{
    try { convertTimezone($request); } catch (PipelineException) { return; }
    throw new RuntimeException('PipelineException erwartet');
}
$failed = 0;
foreach ($tests as $name => $test) {
    try { $test(); echo "OK: $name\n"; }
    catch (Throwable $error) { ++$failed; fwrite(STDERR, "FEHLER: $name: {$error->getMessage()}\n"); }
}
echo count($tests) . " Tests, $failed Fehler\n";
exit($failed === 0 ? 0 : 1);
