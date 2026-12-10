<?php

declare(strict_types=1);

namespace TimePipeline\Stage;

use TimePipeline\Exception\InstantMismatchException;
use TimePipeline\Exception\InvalidStageInputException;
use TimePipeline\Exception\ResultValidationException;
use TimePipeline\Stage;
use TimePipeline\ValueObject\ConversionResult;
use TimePipeline\ValueObject\ValidatedConversion;

/**
 * Stage 3 — verify the result.
 *
 * Input:  ConversionResult (from stage 2)
 * Output:  ValidatedConversion (verified conversion + DST finding)
 *
 * Input validation — three independent checks:
 *  1. Instant preserved: UTC epoch of source and result identical
 *     (InstantMismatchException, otherwise).
 *  2. Target zone correct: the result lies in the requested zone.
 *  3. Round-trip: back into the source zone yields the same instant.
 *
 * Computation:
 *  - Wraps the verified conversion in ValidatedConversion; the DST finding
 *    of the input side travels along.
 *
 * @implements Stage<ConversionResult, ValidatedConversion>
 */
final class ResultValidationStage implements Stage
{
    public function name(): string
    {
        return 'Ergebnis-Prüfung';
    }

    public function validate(mixed $input): void
    {
        if (!$input instanceof ConversionResult) {
            throw InvalidStageInputException::forStage($this->name(), ConversionResult::class, $input);
        }

        if ($input->source->epoch() !== $input->converted->epoch()) {
            throw new InstantMismatchException($input->source->epoch(), $input->converted->epoch());
        }

        if ($input->converted->zoneName() !== $input->targetZoneName) {
            throw new ResultValidationException(sprintf(
                'Ergebnis liegt in Zone "%s", erwartet wurde die Ziel-Zone "%s".',
                $input->converted->zoneName(),
                $input->targetZoneName,
            ));
        }

        $roundTrip = $input->converted->toZone($input->source->zoneName());
        if ($roundTrip->epoch() !== $input->source->epoch()) {
            throw new ResultValidationException(sprintf(
                'Round-Trip %s → %s → %s bewahrt den Zeitpunkt nicht (Epochen %d vs. %d).',
                $input->source->zoneName(),
                $input->targetZoneName,
                $input->source->zoneName(),
                $roundTrip->epoch(),
                $input->source->epoch(),
            ));
        }
    }

    public function apply(mixed $input): mixed
    {
        if (!$input instanceof ConversionResult) {
            throw InvalidStageInputException::forStage($this->name(), ConversionResult::class, $input);
        }

        return new ValidatedConversion(
            $input->source,
            $input->converted,
            $input->source->epoch(),
            $input->source->zoneName(),
            $input->targetZoneName,
            $input->source->occurrence,
        );
    }
}
