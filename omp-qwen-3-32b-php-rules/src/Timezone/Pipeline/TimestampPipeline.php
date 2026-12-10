<?php

declare(strict_types=1);

namespace App\Timezone\Pipeline;

use App\Timezone\Domain\Model\ZoneName;
use App\Timezone\Pipeline\Stage\ConvertToTargetZoneStage;
use App\Timezone\Pipeline\Stage\FormatOutputStage;
use App\Timezone\Pipeline\Stage\ValidateInputStage;
use App\Timezone\Pipeline\Stage\VerifyResultStage;

/**
 * The step chain: validate → convert → verify → format output. Every stage
 * is its own class with its own computation and its own
 * input validation; here they are only applied in this order.
 */
final class TimestampPipeline
{
    public function __construct(
        private readonly ValidateInputStage $validateInput,
        private readonly ConvertToTargetZoneStage $convertToTargetZone,
        private readonly VerifyResultStage $verifyResult,
        private readonly FormatOutputStage $formatOutput,
    ) {
    }

    public static function withDefaultStages(): self
    {
        return new self(
            new ValidateInputStage(),
            new ConvertToTargetZoneStage(),
            new VerifyResultStage(),
            new FormatOutputStage(),
        );
    }

    /**
     * Runs a timestamp through the complete chain: received in
     * zone A, converted, verified and output in zone B.
     */
    public function run(string $rawTimestamp, ZoneName $sourceZone, ZoneName $targetZone): string
    {
        $timestamp = ($this->validateInput)($rawTimestamp, $sourceZone);
        $converted = ($this->convertToTargetZone)($timestamp, $targetZone);
        $verified = ($this->verifyResult)($timestamp, $converted, $targetZone);

        return ($this->formatOutput)($verified);
    }
}
