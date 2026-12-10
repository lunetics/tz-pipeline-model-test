<?php

declare(strict_types=1);

namespace TimePipeline;

use DateTimeZone;
use TimePipeline\Stage\FormattingStage;
use TimePipeline\Stage\ParseTimestampStage;
use TimePipeline\Stage\ResultValidationStage;
use TimePipeline\Stage\ZoneConversionStage;
use TimePipeline\ValueObject\ConversionReport;
use TimePipeline\ValueObject\TimestampInput;

/**
 * Convenient entry into the step chain: chains the four stages
 * (validate input → convert → verify result → format output) and
 * runs them on an input.
 *
 * The chain stays a real chain — every convert() call builds the
 * four stages explicitly (with the call contexts target zone and
 * format) and applies them one after another via StagePipeline;
 * nothing is hidden in a god object.
 */
final class TimestampPipeline
{
    public const DEFAULT_INPUT_FORMAT = 'Y-m-d H:i:s';
    public const DEFAULT_OUTPUT_FORMAT = 'Y-m-d H:i:s T';

    public function __construct(
        private readonly string $inputFormat = self::DEFAULT_INPUT_FORMAT,
        private readonly string $outputFormat = self::DEFAULT_OUTPUT_FORMAT,
    ) {
    }

    /**
     * Runs a raw input through the entire chain.
     *
     * @throws Exception\PipelineException when a stage cannot validate
     *         its input.
     */
    public function convert(TimestampInput $input, DateTimeZone|string $targetZone): ConversionReport
    {
        $pipeline = (new StagePipeline())
            ->pipe(new ParseTimestampStage($this->inputFormat))
            ->pipe(new ZoneConversionStage($targetZone))
            ->pipe(new ResultValidationStage())
            ->pipe(new FormattingStage($this->outputFormat));

        /** @var ConversionReport $report */
        $report = $pipeline->run($input);

        return $report;
    }

    /**
     * Convenience for the most common case: pass raw strings instead
     * of value objects.
     *
     * @throws Exception\PipelineException
     */
    public function convertString(string $rawTimestamp, string $sourceZoneName, DateTimeZone|string $targetZone): ConversionReport
    {
        return $this->convert(new TimestampInput($rawTimestamp, $sourceZoneName), $targetZone);
    }
}
