<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use TzPipeline\{Pipeline, RawRequest, ValidateInputStage, LocalTimeResolver, VerifyResultStage, Conversion};
use TzPipeline\{EmptyInputException, InvalidTimeZoneException, InvalidTimestampException};
use TzPipeline\{NonexistentLocalTimeException, AmbiguousLocalTimeException, InconsistentResultException};

$tests = [];
function test(string $name, callable $fn): void { global $tests; $tests[$name] = $fn; }
function eq(mixed $exp, mixed $act): void { if ($exp !== $act) throw new RuntimeException('erwartet ' . var_export($exp, true) . ', erhalten ' . var_export($act, true)); }
function throws(string $class, callable $fn): void {
    try { $fn(); } catch (Throwable $e) { if ($e instanceof $class) return; throw new RuntimeException("falsche Exception " . $e::class . ': ' . $e->getMessage()); }
    throw new RuntimeException("$class nicht geworfen");
}
$p = Pipeline::standard();

test('einfache Umrechnung Sommer Berlin→New York', fn() =>
    eq('2026-07-01T06:00:00-04:00', $p->convert('2026-07-01 12:00', 'Europe/Berlin', 'America/New_York')->isoTarget));
test('Umrechnung Winter Berlin→New York', fn() =>
    eq('2026-01-15T06:00:00-05:00', $p->convert('2026-01-15 12:00:00', 'Europe/Berlin', 'America/New_York')->isoTarget));
test('ISO-T-Format akzeptiert', fn() =>
    eq('2026-01-15T11:00:00+00:00', $p->convert('2026-01-15T12:00', 'Europe/Berlin', 'UTC')->isoTarget));
test('ungültige Zielzone', fn() => throws(InvalidTimeZoneException::class, fn() => $p->convert('2026-01-01 00:00', 'UTC', 'Mars/Olympus')));
test('ungültige Quellzone', fn() => throws(InvalidTimeZoneException::class, fn() => $p->convert('2026-01-01 00:00', 'Nope', 'UTC')));
test('Offset/Abkürzung als Zone abgelehnt', function () use ($p) {
    throws(InvalidTimeZoneException::class, fn() => $p->convert('2026-01-01 00:00', '+02:00', 'UTC'));
    throws(InvalidTimeZoneException::class, fn() => $p->convert('2026-01-01 00:00', 'EST', 'UTC'));
});
test('leerer Zeitstempel', function () use ($p) {
    throws(EmptyInputException::class, fn() => $p->convert('', 'UTC', 'UTC'));
    throws(EmptyInputException::class, fn() => $p->convert('   ', 'UTC', 'UTC'));
});
test('leere Zone', fn() => throws(EmptyInputException::class, fn() => $p->convert('2026-01-01 00:00', '', 'UTC')));
test('Müll-Zeitstempel', fn() => throws(InvalidTimestampException::class, fn() => $p->convert('gestern', 'UTC', 'UTC')));
test('30. Februar wird nicht verschoben', fn() => throws(InvalidTimestampException::class, fn() => $p->convert('2026-02-30 10:00', 'UTC', 'UTC')));
test('Stunde 24 abgelehnt', fn() => throws(InvalidTimestampException::class, fn() => $p->convert('2026-01-01 24:00', 'UTC', 'UTC')));
test('DST-Lücke (Frühjahr) wird abgelehnt', fn() => throws(NonexistentLocalTimeException::class, fn() => $p->convert('2026-03-29 02:30', 'Europe/Berlin', 'UTC')));
test('DST-Mehrdeutigkeit (Herbst) wird abgelehnt', fn() => throws(AmbiguousLocalTimeException::class, fn() => $p->convert('2026-10-25 02:30', 'Europe/Berlin', 'UTC')));
test('direkt vor/nach DST-Lücke gültig', function () use ($p) {
    eq('2026-03-29T00:30:00+00:00', $p->convert('2026-03-29 01:30', 'Europe/Berlin', 'UTC')->isoTarget);
    eq('2026-03-29T01:00:00+00:00', $p->convert('2026-03-29 03:00', 'Europe/Berlin', 'UTC')->isoTarget);
});
test('Zeiten außerhalb Herbst-Überlappung eindeutig', function () use ($p) {
    eq('2026-10-24T23:59:00+00:00', $p->convert('2026-10-25 01:59', 'Europe/Berlin', 'UTC')->isoTarget);
    eq('2026-10-25T02:00:00+00:00', $p->convert('2026-10-25 03:00', 'Europe/Berlin', 'UTC')->isoTarget);
});
test('USA/EU-Umstellung versetzt: Offset-Differenz ändert sich', function () use ($p) {
    eq('2026-03-15T08:00:00-04:00', $p->convert('2026-03-15 13:00', 'Europe/Berlin', 'America/New_York')->isoTarget);
    eq('2026-03-30T07:00:00-04:00', $p->convert('2026-03-30 13:00', 'Europe/Berlin', 'America/New_York')->isoTarget);
});
test('Mitternachtsüberlauf vorwärts über Jahreswechsel', function () use ($p) {
    $r = $p->convert('2026-12-31 23:30', 'Europe/Berlin', 'Asia/Tokyo');
    eq('2027-01-01T07:30:00+09:00', $r->isoTarget);
    eq(1, $r->dayShift);
});
test('Mitternachtsüberlauf rückwärts', function () use ($p) {
    $r = $p->convert('2027-01-01 00:30', 'Europe/Berlin', 'America/New_York');
    eq('2026-12-31T18:30:00-05:00', $r->isoTarget);
    eq(-1, $r->dayShift);
});
test('Schaltjahr: 29. Februar + Überlauf', function () use ($p) {
    eq('2028-03-01T06:00:00+09:00', $p->convert('2028-02-29 21:00', 'UTC', 'Asia/Tokyo')->isoTarget);
    throws(InvalidTimestampException::class, fn() => $p->convert('2027-02-29 10:00', 'UTC', 'UTC'));
});
test('Halbstunden-Zone Indien', fn() => eq('2026-06-01T17:30:00+05:30', $p->convert('2026-06-01 12:00', 'UTC', 'Asia/Kolkata')->isoTarget));
test('kein Tageswechsel → dayShift 0', fn() => eq(0, $p->convert('2026-06-01 12:00', 'UTC', 'Europe/Berlin')->dayShift));
test('Ausgabetext enthält Hinweis auf Tageswechsel', fn() =>
    eq(true, str_contains($p->convert('2026-12-31 23:30', 'Europe/Berlin', 'Asia/Tokyo')->text, '(+1 Tag)')));
test('Stufe verify erkennt inkonsistentes Ergebnis', function () {
    $a = new DateTimeImmutable('2026-01-01 00:00', new DateTimeZone('UTC'));
    $b = $a->modify('+1 hour');
    throws(InconsistentResultException::class, fn() => (new VerifyResultStage())->process(new Conversion($a, $b)));
});
test('Stufe lehnt falschen Eingabetyp ab', fn() =>
    throws(InvalidTimestampException::class, fn() => (new ValidateInputStage(new LocalTimeResolver()))->validate(new stdClass())));
test('Fehler tragen Stufennamen', function () use ($p) {
    try { $p->convert('', 'UTC', 'UTC'); } catch (TzPipeline\PipelineException $e) { eq('validate-input', $e->stage); return; }
    throw new RuntimeException('keine Exception');
});

$failed = 0;
foreach ($tests as $name => $fn) {
    try { $fn(); echo "OK    $name\n"; }
    catch (Throwable $e) { $failed++; echo "FAIL  $name: {$e->getMessage()}\n"; }
}
printf("\n%d Tests, %d fehlgeschlagen\n", count($tests), $failed);
exit($failed === 0 ? 0 : 1);
