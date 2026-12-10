<?php

declare(strict_types=1);

namespace App\Tests\TimeConversion\Application\Pipeline;

use App\TimeConversion\Application\Pipeline\ConversionRequest;
use App\TimeConversion\Application\Pipeline\ConvertedTimestamp;
use App\TimeConversion\Application\Pipeline\FormattedConversion;
use App\TimeConversion\Application\Pipeline\Stage\ConvertToTargetZoneStage;
use App\TimeConversion\Application\Pipeline\Stage\ValidateInputStage;
use App\TimeConversion\Application\Pipeline\Stage\VerifyResultStage;
use App\TimeConversion\Application\Pipeline\TimeZoneConversionPipeline;
use App\TimeConversion\Application\Pipeline\ValidatedRequest;
use App\TimeConversion\Application\Pipeline\VerifiedConversion;
use App\TimeConversion\Domain\Enum\GapPolicy;
use App\TimeConversion\Domain\Enum\OverlapPolicy;

/**
 * Baut die Eingabe einer Stufe aus den echten Vorstufen, nicht aus angenommenen Werten
 * (core/testing Gebot 1, Gegenstück aus dem Original). Negativtests verändern danach gezielt ein Feld.
 * run() treibt die ganze Kette wie ein Aufrufer von außen.
 */
final class PipelineFixture
{
    public static function validated(
        string $timestamp,
        string $sourceZone,
        string $targetZone,
        GapPolicy $gap = GapPolicy::Reject,
        OverlapPolicy $overlap = OverlapPolicy::Reject,
    ): ValidatedRequest {
        return (new ValidateInputStage())->process(
            new ConversionRequest($timestamp, $sourceZone, $targetZone, $gap, $overlap),
        );
    }

    public static function converted(string $timestamp, string $sourceZone, string $targetZone): ConvertedTimestamp
    {
        return (new ConvertToTargetZoneStage())->process(self::validated($timestamp, $sourceZone, $targetZone));
    }

    public static function verified(string $timestamp, string $sourceZone, string $targetZone): VerifiedConversion
    {
        return (new VerifyResultStage())->process(self::converted($timestamp, $sourceZone, $targetZone));
    }

    public static function run(
        string $timestamp,
        string $sourceZone,
        string $targetZone,
        GapPolicy $gap = GapPolicy::Reject,
        OverlapPolicy $overlap = OverlapPolicy::Reject,
    ): FormattedConversion {
        return (new TimeZoneConversionPipeline())->run(
            new ConversionRequest($timestamp, $sourceZone, $targetZone, $gap, $overlap),
        );
    }
}
