<?php

declare(strict_types=1);

use TimezonePipeline\ConversionException;
use TimezonePipeline\ConversionResult;
use TimezonePipeline\ConvertTimezone;
use TimezonePipeline\FormatOutput;
use TimezonePipeline\InputValidationException;
use TimezonePipeline\OutputValidationException;
use TimezonePipeline\Pipeline;
use TimezonePipeline\PipelineException;
use TimezonePipeline\ResultValidationException;
use TimezonePipeline\ValidatedInput;
use TimezonePipeline\VerifyResult;

require_once __DIR__ . '/Pipeline.php';

function expectSame(string $expected, string $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException("Erwartet: {$expected}\nErhalten: {$actual}");
    }
}

/** @param class-string<PipelineException> $expectedType */
function expectException(string $expectedType, string $messagePart, callable $operation): void
{
    try {
        $operation();
    } catch (PipelineException $error) {
        if (!$error instanceof $expectedType || !str_contains($error->getMessage(), $messagePart)) {
            throw new RuntimeException('Unerwarteter Pipeline-Fehler: ' . $error::class . ' – ' . $error->getMessage(), 0, $error);
        }

        return;
    }

    throw new RuntimeException("Erwartete Exception blieb aus: {$expectedType}");
}

$pipeline = new Pipeline();
$tests = [
    'Ungültige Quellzone und ungültige Zielzone' => static function () use ($pipeline): void {
        expectException(
            InputValidationException::class,
            'Quellzone',
            fn () => $pipeline->run('2025-01-01 12:00:00', 'Europe/Atlantis', 'UTC'),
        );
        expectException(
            InputValidationException::class,
            'Zielzone',
            fn () => $pipeline->run('2025-01-01 12:00:00', 'UTC', '+02:00'),
        );
    },
    'Beginn der Sommerzeit in der Zielzone' => static function () use ($pipeline): void {
        expectSame(
            '2025-03-30 01:59:59 +01:00 [Europe/Berlin]',
            $pipeline->run('2025-03-30 00:59:59', 'UTC', 'Europe/Berlin'),
        );
        expectSame(
            '2025-03-30 03:00:00 +02:00 [Europe/Berlin]',
            $pipeline->run('2025-03-30 01:00:00', 'UTC', 'Europe/Berlin'),
        );
        expectSame(
            '2025-03-30 01:00:00 +00:00 [UTC]',
            $pipeline->run('2025-03-30 03:00:00', 'Europe/Berlin', 'UTC'),
        );
    },
    'Übersprungene Ortszeit in der Quellzone' => static function () use ($pipeline): void {
        expectException(
            InputValidationException::class,
            'existiert',
            fn () => $pipeline->run('2025-03-30 02:30:00', 'Europe/Berlin', 'UTC'),
        );
    },
    'Wiederholte Stunde am Ende der Sommerzeit' => static function () use ($pipeline): void {
        expectException(
            InputValidationException::class,
            'mehrdeutig',
            fn () => $pipeline->run('2025-10-26 02:30:00', 'Europe/Berlin', 'UTC'),
        );
        expectSame(
            '2025-10-26 02:30:00 +02:00 [Europe/Berlin]',
            $pipeline->run('2025-10-26 00:30:00', 'UTC', 'Europe/Berlin'),
        );
        expectSame(
            '2025-10-26 02:30:00 +01:00 [Europe/Berlin]',
            $pipeline->run('2025-10-26 01:30:00', 'UTC', 'Europe/Berlin'),
        );
    },
    'Sommerzeitlücke von 30 Minuten' => static function () use ($pipeline): void {
        expectException(
            InputValidationException::class,
            'existiert',
            fn () => $pipeline->run('2025-10-05 02:15:00', 'Australia/Lord_Howe', 'UTC'),
        );
        expectSame(
            '2025-10-04 15:30:00 +00:00 [UTC]',
            $pipeline->run('2025-10-05 02:30:00', 'Australia/Lord_Howe', 'UTC'),
        );
    },
    'Mitternacht mit Jahreswechsel in beide Richtungen' => static function () use ($pipeline): void {
        expectSame(
            '2026-01-01 00:00:00 +09:00 [Asia/Tokyo]',
            $pipeline->run('2025-12-31 15:00:00', 'UTC', 'Asia/Tokyo'),
        );
        expectSame(
            '2025-12-31 15:00:00 +00:00 [UTC]',
            $pipeline->run('2026-01-01 00:00:00', 'Asia/Tokyo', 'UTC'),
        );
    },
    'Leere oder ausschließlich aus Leerzeichen bestehende Eingabe' => static function () use ($pipeline): void {
        foreach (['', " \t"] as $empty) {
            expectException(
                InputValidationException::class,
                'leer',
                fn () => $pipeline->run($empty, 'UTC', 'Europe/Berlin'),
            );
        }
    },
    'Ungültiges Kalenderdatum und ungültige Uhrzeit' => static function () use ($pipeline): void {
        foreach (['2025-02-29 12:00:00', '2025-01-01 24:00:00', '2025-01-01 12:00:60'] as $invalid) {
            expectException(
                InputValidationException::class,
                'ungültig',
                fn () => $pipeline->run($invalid, 'UTC', 'Asia/Tokyo'),
            );
        }
    },
    'Umrechnung prüft die Eingabepräzision' => static function (): void {
        $utc = new DateTimeZone('UTC');
        $input = new ValidatedInput(new DateTimeImmutable('2025-01-01 12:00:00.123456', $utc), $utc);
        expectException(ConversionException::class, 'sekundengenau', fn () => (new ConvertTimezone())->apply($input));
    },
    'Ergebnisprüfung erkennt eine falsche Zone und einen verschobenen Zeitpunkt' => static function (): void {
        $source = new DateTimeImmutable('2025-01-01 12:00:00', new DateTimeZone('UTC'));
        $targetZone = new DateTimeZone('Asia/Tokyo');
        $input = new ValidatedInput($source, $targetZone);
        $verify = new VerifyResult();

        expectException(
            ResultValidationException::class,
            'Ergebniszone',
            fn () => $verify->apply(new ConversionResult($input, $source)),
        );
        expectException(
            ResultValidationException::class,
            'Zeitpunkt',
            fn () => $verify->apply(new ConversionResult($input, new DateTimeImmutable('2025-01-01 12:00:00', $targetZone))),
        );
    },
    'Ausgabegrenze und historische Offset-Sekunden' => static function (): void {
        $utc = new DateTimeZone('UTC');
        $format = new FormatOutput();
        $outsideRange = new DateTimeImmutable('+10000-01-01 00:00:00', $utc);
        expectException(OutputValidationException::class, 'Jahr', fn () => $format->apply($outsideRange));
        $fractional = new DateTimeImmutable('2025-01-01 12:00:00.123456', $utc);
        expectException(OutputValidationException::class, 'sekundengenau', fn () => $format->apply($fractional));

        $historical = new DateTimeImmutable('1900-01-01 12:00:00', new DateTimeZone('Europe/Paris'));
        expectSame('1900-01-01 12:00:00 +00:09:21 [Europe/Paris]', $format->apply($historical));
    },
];

$failures = 0;
foreach ($tests as $name => $test) {
    try {
        $test();
        echo "[OK] {$name}", PHP_EOL;
    } catch (Throwable $error) {
        ++$failures;
        fwrite(STDERR, "[FEHLER] {$name}: " . $error->getMessage() . PHP_EOL);
    }
}

printf("%d Tests, %d Fehler\n", count($tests), $failures);
exit($failures === 0 ? 0 : 1);
