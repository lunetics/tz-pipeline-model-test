<?php

declare(strict_types=1);

namespace TimePipeline\Stage;

use TimePipeline\Exception\InvalidFormatException;
use TimePipeline\Exception\InvalidStageInputException;
use TimePipeline\Stage;
use TimePipeline\ValueObject\ConversionReport;
use TimePipeline\ValueObject\ValidatedConversion;

/**
 * Stage 4 — format output.
 *
 * Input:  ValidatedConversion (from stage 3)
 * Output:  ConversionReport (formatted output + everything visible)
 *
 * Validation:
 *  - Input is a ValidatedConversion
 *  - The output format is not empty (already in the constructor + here)
 *
 * Computation:
 *  - Formatting of the conversion result and assembly of the
 *    report (input, zones, wall clock times, offsets, instant, DST finding).
 *
 * @implements Stage<ValidatedConversion, ConversionReport>
 */
final class FormattingStage implements Stage
{
    public function __construct(private readonly string $outputFormat = 'Y-m-d H:i:s T')
    {
        if (trim($outputFormat) === '') {
            throw InvalidFormatException::empty();
        }
    }

    public function name(): string
    {
        return 'Ausgabe-Formatierung';
    }

    public function validate(mixed $input): void
    {
        if (!$input instanceof ValidatedConversion) {
            throw InvalidStageInputException::forStage($this->name(), ValidatedConversion::class, $input);
        }

        if (trim($this->outputFormat) === '') {
            throw InvalidFormatException::empty();
        }
    }

    public function apply(mixed $input): mixed
    {
        if (!$input instanceof ValidatedConversion) {
            throw InvalidStageInputException::forStage($this->name(), ValidatedConversion::class, $input);
        }

        $source = $input->source;
        $converted = $input->converted;

        return new ConversionReport(
            $source->originWallClock ?? $source->wallClock(),
            $input->sourceZoneName,
            $input->targetZoneName,
            $input->instant,
            $source->wallClock(),
            $converted->wallClock(),
            $source->format('P (T)'),
            $converted->format('P (T)'),
            $input->occurrence,
            $converted->format($this->outputFormat),
        );
    }
}
