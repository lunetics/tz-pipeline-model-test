<?php

declare(strict_types=1);

use TzPipeline\Error\ConversionException;
use TzPipeline\Error\ErrorCode;
use TzPipeline\Model\ConvertedTime;
use TzPipeline\Model\LocalTimeKind;
use TzPipeline\Model\ValidatedRequest;
use TzPipeline\Stage\ZoneConversionStage;
use TzPipeline\Tests\Harness\Assert;
use TzPipeline\Tests\Harness\TestSuite;

return static function (TestSuite $suite): void {
    $stage = new ZoneConversionStage();
    $convert = static fn (string $local, string $from, string $to): ConvertedTime => $stage->apply(
        new ValidatedRequest(new DateTimeImmutable($local, new DateTimeZone($from)), new DateTimeZone($to)),
    );

    // --- base case -----------------------------------------------------------

    $suite->add('Stufe 2: gleicher Kalendertag (Berlin Winter → New York)', static function () use ($convert): void {
        $result = $convert('2024-01-15 12:00', 'Europe/Berlin', 'America/New_York');
        Assert::same('2024-01-15T06:00:00-05:00', $result->targetTime->format(DATE_ATOM));
        Assert::same(0, $result->dayShift);
        Assert::same('America/New_York', $result->requestedTargetZone->getName());
    });

    // --- date overflow (midnight) --------------------------------------------

    $overflow = [
        'Mitternacht vorwärts: Berlin 23:30 → Tokio Folgetag' => ['2024-06-15 23:30', 'Europe/Berlin', 'Asia/Tokyo', '2024-06-16T06:30:00+09:00', 1],
        'Mitternacht rückwärts: Tokio 08:00 → Los Angeles Vortag' => ['2024-06-15 08:00', 'Asia/Tokyo', 'America/Los_Angeles', '2024-06-14T16:00:00-07:00', -1],
        'Mitternacht exakt: UTC 00:00 → New York Vortag' => ['2024-06-15 00:00', 'UTC', 'America/New_York', '2024-06-14T20:00:00-04:00', -1],
        'Jahreswechsel vorwärts: UTC Silvester → Tokio Neujahr' => ['2024-12-31 23:30', 'UTC', 'Asia/Tokyo', '2025-01-01T08:30:00+09:00', 1],
        'Jahreswechsel rückwärts: UTC Neujahr → New York Silvester' => ['2025-01-01 03:00', 'UTC', 'America/New_York', '2024-12-31T22:00:00-05:00', -1],
        'Monatsende ins Schaltjahr: UTC 28.02. → Auckland 29.02.' => ['2024-02-28 20:00', 'UTC', 'Pacific/Auckland', '2024-02-29T09:00:00+13:00', 1],
        'Monatsanfang zurück auf 29.02.: UTC 01.03. → New York' => ['2024-03-01 02:00', 'UTC', 'America/New_York', '2024-02-29T21:00:00-05:00', -1],
        'zwei Tage vorwärts: Pago Pago (−11) → Kiritimati (+14)' => ['2024-06-15 23:30', 'Pacific/Pago_Pago', 'Pacific/Kiritimati', '2024-06-17T00:30:00+14:00', 2],
        'zwei Tage rückwärts: Kiritimati (+14) → Pago Pago (−11)' => ['2024-06-17 00:30', 'Pacific/Kiritimati', 'Pacific/Pago_Pago', '2024-06-15T23:30:00-11:00', -2],
    ];
    foreach ($overflow as $case => [$local, $from, $to, $expected, $shift]) {
        $suite->add("Stufe 2: {$case}", static function () use ($convert, $local, $from, $to, $expected, $shift): void {
            $result = $convert($local, $from, $to);
            Assert::same($expected, $result->targetTime->format(DATE_ATOM));
            Assert::same($shift, $result->dayShift, 'Tagesverschiebung');
        });
    }

    // --- DST / daylight saving in the target zone ----------------------------

    $suite->add('Stufe 2: DST-Beginn in der Zielzone – eine Sekunde Abstand, eine Stunde Sprung', static function () use ($convert): void {
        Assert::same('2024-03-31T01:59:59+01:00', $convert('2024-03-31 00:59:59', 'UTC', 'Europe/Berlin')->targetTime->format(DATE_ATOM));
        Assert::same('2024-03-31T03:00:00+02:00', $convert('2024-03-31 01:00:00', 'UTC', 'Europe/Berlin')->targetTime->format(DATE_ATOM));
    });

    $suite->add('Stufe 2: DST-Ende in der Zielzone – zwei Zeitpunkte, gleiche Wanduhr, anderer Offset', static function () use ($convert): void {
        Assert::same('2024-10-27T02:30:00+02:00', $convert('2024-10-27 00:30', 'UTC', 'Europe/Berlin')->targetTime->format(DATE_ATOM));
        Assert::same('2024-10-27T02:30:00+01:00', $convert('2024-10-27 01:30', 'UTC', 'Europe/Berlin')->targetTime->format(DATE_ATOM));
    });

    $suite->add('Stufe 2: DST asynchron (USA schon Sommerzeit, EU noch nicht) → 5 statt 6 Stunden', static function () use ($convert): void {
        Assert::same('2024-01-20T06:00:00-05:00', $convert('2024-01-20 12:00', 'Europe/Berlin', 'America/New_York')->targetTime->format(DATE_ATOM));
        Assert::same('2024-03-20T07:00:00-04:00', $convert('2024-03-20 12:00', 'Europe/Berlin', 'America/New_York')->targetTime->format(DATE_ATOM));
    });

    $suite->add('Stufe 2: Art der Ortszeit-Auflösung wird durchgereicht', static function () use ($stage): void {
        $earlier0230 = (new DateTimeImmutable('2024-10-27 00:30', new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Europe/Berlin'));
        $input = new ValidatedRequest($earlier0230, new DateTimeZone('UTC'), LocalTimeKind::AmbiguousEarlier);
        Assert::same(LocalTimeKind::AmbiguousEarlier, $stage->apply($input)->localTimeKind);
    });

    // --- validation of the input ---------------------------------------------

    $suite->add('Stufe 2: Quellzeit mit festem Offset statt Regelzone → UNSUPPORTED_TIME_ZONE_TYPE', static function () use ($stage): void {
        $input = new ValidatedRequest(new DateTimeImmutable('2024-01-01T10:00:00+02:00'), new DateTimeZone('UTC'));
        Assert::pipelineError(ConversionException::class, ErrorCode::UnsupportedTimeZoneType, static fn () => $stage->apply($input));
    });

    $suite->add('Stufe 2: Zielzone als Abkürzung (EST) → UNSUPPORTED_TIME_ZONE_TYPE', static function () use ($stage): void {
        $input = new ValidatedRequest(new DateTimeImmutable('2024-01-01 10:00', new DateTimeZone('UTC')), new DateTimeZone('EST'));
        Assert::pipelineError(ConversionException::class, ErrorCode::UnsupportedTimeZoneType, static fn () => $stage->apply($input));
    });

    $suite->add('Stufe 2: Quelljahr außerhalb 0001–9999 → YEAR_OUT_OF_RANGE', static function () use ($stage): void {
        $year10000 = (new DateTimeImmutable('2000-01-01 00:00', new DateTimeZone('UTC')))->setDate(10000, 1, 1);
        $input = new ValidatedRequest($year10000, new DateTimeZone('Asia/Tokyo'));
        Assert::pipelineError(ConversionException::class, ErrorCode::YearOutOfRange, static fn () => $stage->apply($input));
    });
};
