<?php

declare(strict_types=1);

use TzPipeline\Error\ErrorCode;
use TzPipeline\Error\OutputException;
use TzPipeline\Model\ConversionReport;
use TzPipeline\Model\LocalTimeKind;
use TzPipeline\Model\VerifiedConversion;
use TzPipeline\Stage\OutputFormattingStage;
use TzPipeline\Tests\Harness\Assert;
use TzPipeline\Tests\Harness\TestSuite;

return static function (TestSuite $suite): void {
    $stage = new OutputFormattingStage();
    $format = static function (string $local, string $from, string $to, int $dayShift, LocalTimeKind $kind = LocalTimeKind::Unique) use ($stage): ConversionReport {
        $source = new DateTimeImmutable($local, new DateTimeZone($from));

        return $stage->apply(new VerifiedConversion($source, $source->setTimezone(new DateTimeZone($to)), $dayShift, $kind));
    };

    $suite->add('Stufe 4: Report enthält ISO 8601, Zone, Abkürzung, Offset und Sommerzeit-Flag', static function () use ($format): void {
        $report = $format('2024-06-15 23:30', 'Europe/Berlin', 'Asia/Tokyo', 1);
        Assert::same('2024-06-15T23:30:00+02:00', $report->source->iso8601);
        Assert::same('Europe/Berlin', $report->source->zone);
        Assert::same('CEST', $report->source->abbreviation);
        Assert::same('+02:00', $report->source->utcOffset);
        Assert::same(true, $report->source->isDaylightSavingTime);
        Assert::same('2024-06-16T06:30:00+09:00', $report->target->iso8601);
        Assert::same('JST', $report->target->abbreviation);
        Assert::same(false, $report->target->isDaylightSavingTime);
        Assert::same(1, $report->dayShift);
    });

    $suite->add('Stufe 4: Zusammenfassung beschreibt Folgetag und Sommerzeit', static function () use ($format): void {
        Assert::same(
            '2024-06-15T23:30:00+02:00 Europe/Berlin (CEST, Sommerzeit) → 2024-06-16T06:30:00+09:00 Asia/Tokyo (JST) · Folgetag (+1 Tag)',
            $format('2024-06-15 23:30', 'Europe/Berlin', 'Asia/Tokyo', 1)->summary,
        );
    });

    $suite->add('Stufe 4: Tagesverschiebung als Text (Vortag, gleicher Tag, ±2 Tage)', static function () use ($format): void {
        Assert::contains('Vortag (-1 Tag)', $format('2024-06-15 08:00', 'Asia/Tokyo', 'America/Los_Angeles', -1)->summary);
        Assert::contains('gleicher Kalendertag', $format('2024-06-15 12:00', 'UTC', 'Europe/Berlin', 0)->summary);
        Assert::contains('+2 Tage', $format('2024-06-15 23:30', 'Pacific/Pago_Pago', 'Pacific/Kiritimati', 2)->summary);
        Assert::contains('-2 Tage', $format('2024-06-17 00:30', 'Pacific/Kiritimati', 'Pacific/Pago_Pago', -2)->summary);
    });

    $suite->add('Stufe 4: gewählte Variante einer mehrdeutigen Ortszeit wird ausgewiesen', static function () use ($format): void {
        $report = $format('2024-10-27T02:30:00', 'Europe/Berlin', 'UTC', 0, LocalTimeKind::AmbiguousLater);
        Assert::contains('mehrdeutige Ortszeit: spätere Variante gewählt', $report->summary);
        Assert::same(LocalTimeKind::AmbiguousLater, $report->localTimeKind);
    });

    $suite->add('Stufe 4: Abkürzung entfällt, wenn sie dem Zonennamen entspricht (UTC)', static function () use ($format): void {
        Assert::contains('+00:00 UTC ·', $format('2024-01-15 12:00', 'Europe/Berlin', 'UTC', 0)->summary);
    });

    $suite->add('Stufe 4: Zieljahr 10000 ist nicht darstellbar → YEAR_OUT_OF_RANGE', static function () use ($stage): void {
        $source = new DateTimeImmutable('9999-12-31 23:00', new DateTimeZone('Europe/Berlin'));
        $target = $source->setTimezone(new DateTimeZone('Pacific/Kiritimati'));
        Assert::pipelineError(OutputException::class, ErrorCode::YearOutOfRange, static fn () => $stage->apply(new VerifiedConversion($source, $target, 1)));
    });
};
