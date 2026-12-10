<?php

declare(strict_types=1);

namespace TimePipeline\Stage;

use DateTimeZone;
use TimePipeline\Exception\InvalidStageInputException;
use TimePipeline\Stage;
use TimePipeline\ValueObject\ConversionResult;
use TimePipeline\ValueObject\Timestamp;

/**
 * Stage 2 — convert into the target zone.
 *
 * Input:  Timestamp (from stage 1)
 * Output:  ConversionResult (source + converted timestamp + target zone name)
 *
 * Input validation:
 *  - Input is a Timestamp
 *  - The target zone is valid (already in the constructor: InvalidTimezoneException)
 *  - The source zone of the timestamp is still resolvable (defensively)
 *
 * Computation:
 *  - The same instant, represented in the target zone
 *    (DateTimeImmutable::setTimezone) — the UTC epoch stays the same.
 *
 * @implements Stage<Timestamp, ConversionResult>
 */
final class ZoneConversionStage implements Stage
{
    private readonly DateTimeZone $targetZone;

    public function __construct(DateTimeZone|string $targetZone)
    {
        $this->targetZone = Timestamp::resolveZone($targetZone);
    }

    public function name(): string
    {
        return 'Zeitzonen-Umformung';
    }

    public function validate(mixed $input): void
    {
        if (!$input instanceof Timestamp) {
            throw InvalidStageInputException::forStage($this->name(), Timestamp::class, $input);
        }

        // Defensive: without a resolvable source zone the conversion would be undefined.
        Timestamp::resolveZone($input->zoneName());
    }

    public function apply(mixed $input): mixed
    {
        if (!$input instanceof Timestamp) {
            throw InvalidStageInputException::forStage($this->name(), Timestamp::class, $input);
        }

        return new ConversionResult(
            $input,
            $input->toZone($this->targetZone),
            $this->targetZone->getName(),
        );
    }
}
