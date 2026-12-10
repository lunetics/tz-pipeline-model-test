<?php

declare(strict_types=1);

use TzPipeline\Error\ErrorCode;
use TzPipeline\Error\VerificationException;
use TzPipeline\Model\ConvertedTime;
use TzPipeline\Model\LocalTimeKind;
use TzPipeline\Stage\ResultVerificationStage;
use TzPipeline\Tests\Harness\Assert;
use TzPipeline\Tests\Harness\TestSuite;

return static function (TestSuite $suite): void {
    $stage = new ResultVerificationStage();
    $berlin = new DateTimeZone('Europe/Berlin');
    $tokyo = new DateTimeZone('Asia/Tokyo');
    $source = new DateTimeImmutable('2024-06-15 23:30', $berlin);
    $correctTarget = $source->setTimezone($tokyo);

    $suite->add('Stufe 3: korrektes Ergebnis wird unverändert durchgereicht', static function () use ($stage, $source, $correctTarget, $tokyo): void {
        $verified = $stage->apply(new ConvertedTime($source, $correctTarget, $tokyo, 1, LocalTimeKind::AmbiguousLater));
        Assert::same($source, $verified->sourceTime);
        Assert::same($correctTarget, $verified->targetTime);
        Assert::same(1, $verified->dayShift);
        Assert::same(LocalTimeKind::AmbiguousLater, $verified->localTimeKind);
    });

    $suite->add('Stufe 3: anderer Zeitpunkt (eine Stunde daneben) → INSTANT_MISMATCH', static function () use ($stage, $source, $correctTarget, $tokyo): void {
        $wrong = new ConvertedTime($source, $correctTarget->modify('+1 hour'), $tokyo, 1);
        Assert::pipelineError(VerificationException::class, ErrorCode::InstantMismatch, static fn () => $stage->apply($wrong));
    });

    $suite->add('Stufe 3: Abweichung um eine Mikrosekunde → INSTANT_MISMATCH', static function () use ($stage, $source, $correctTarget, $tokyo): void {
        $wrong = new ConvertedTime($source, $correctTarget->modify('+1 microsecond'), $tokyo, 1);
        Assert::pipelineError(VerificationException::class, ErrorCode::InstantMismatch, static fn () => $stage->apply($wrong));
    });

    $suite->add('Stufe 3: richtiger Offset, aber falsche Zone (Seoul statt Tokio) → TARGET_ZONE_MISMATCH', static function () use ($stage, $source, $tokyo): void {
        $seoulTarget = $source->setTimezone(new DateTimeZone('Asia/Seoul'));
        $wrong = new ConvertedTime($source, $seoulTarget, $tokyo, 1);
        Assert::pipelineError(VerificationException::class, ErrorCode::TargetZoneMismatch, static fn () => $stage->apply($wrong));
    });

    $suite->add('Stufe 3: falsch angegebene Tagesverschiebung → DAY_SHIFT_MISMATCH', static function () use ($stage, $source, $correctTarget, $tokyo): void {
        $wrong = new ConvertedTime($source, $correctTarget, $tokyo, 0);
        $e = Assert::pipelineError(VerificationException::class, ErrorCode::DayShiftMismatch, static fn () => $stage->apply($wrong));
        Assert::contains('+0 angegeben, aus den Kalenderdaten folgt +1', $e->getMessage());
    });

    $suite->add('Stufe 3: Datumsüberlauf ins Jahr 10000 → YEAR_OUT_OF_RANGE', static function () use ($stage, $berlin): void {
        $kiritimati = new DateTimeZone('Pacific/Kiritimati');
        $lastHour = new DateTimeImmutable('9999-12-31 23:00', $berlin);
        $overflowed = $lastHour->setTimezone($kiritimati);
        Assert::same('10000-01-01', $overflowed->format('Y-m-d'));
        $input = new ConvertedTime($lastHour, $overflowed, $kiritimati, 1);
        Assert::pipelineError(VerificationException::class, ErrorCode::YearOutOfRange, static fn () => $stage->apply($input));
    });

    $suite->add('Stufe 3: angeforderte Zielzone als fester Offset → UNSUPPORTED_TIME_ZONE_TYPE', static function () use ($stage, $source, $correctTarget): void {
        $input = new ConvertedTime($source, $correctTarget, new DateTimeZone('+09:00'), 1);
        Assert::pipelineError(VerificationException::class, ErrorCode::UnsupportedTimeZoneType, static fn () => $stage->apply($input));
    });
};
