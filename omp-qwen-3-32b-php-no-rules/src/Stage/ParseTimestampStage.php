<?php

declare(strict_types=1);

namespace TimePipeline\Stage;

use DateTimeImmutable;
use TimePipeline\Dst\DstInspector;
use TimePipeline\Dst\WallClockOccurrence;
use TimePipeline\Exception\EmptyTimestampException;
use TimePipeline\Exception\InvalidStageInputException;
use TimePipeline\Exception\UnparseableTimestampException;
use TimePipeline\Stage;
use TimePipeline\ValueObject\Timestamp;
use TimePipeline\ValueObject\TimestampInput;

/**
 * Stage 1 — validate and parse the input.
 *
 * Input:  TimestampInput (raw time + name of source zone A)
 * Output:  Timestamp (bound to the source zone, with provenance and
 *           DST finding of the wall clock time)
 *
 * Input validation:
 *  - Input is a TimestampInput
 *  - Raw time is not empty
 *  - The zone name is valid (InvalidTimezoneException)
 *  - The raw time parses exactly to the input format; what PHP
 *    would normalize (date overflow like "2026-02-30", hour 25,
 *    leap second) is rejected — except for DST resolution
 *    (gap/overlap), which is accepted and noted as platform behaviour.
 *
 * Computation:
 *  - Parsing in the source zone (DateTimeImmutable::createFromFormat)
 *  - Classification of the wall clock time via DstInspector (Unique / Ambiguous /
 *    Nonexistent) — carried along on the timestamp.
 *
 * @implements Stage<TimestampInput, Timestamp>
 */
final class ParseTimestampStage implements Stage
{
    private readonly DstInspector $dstInspector;

    public function __construct(
        private readonly string $inputFormat = 'Y-m-d H:i:s',
        ?DstInspector $dstInspector = null,
    ) {
        $this->dstInspector = $dstInspector ?? new DstInspector($inputFormat);
    }

    public function name(): string
    {
        return 'Eingabe-Validierung';
    }

    public function validate(mixed $input): void
    {
        if (!$input instanceof TimestampInput) {
            throw InvalidStageInputException::forStage($this->name(), TimestampInput::class, $input);
        }

        if (trim($input->rawTimestamp) === '') {
            throw new EmptyTimestampException($input->rawTimestamp);
        }

        $this->parseAndBuild($input);
    }

    public function apply(mixed $input): mixed
    {
        return $this->parseAndBuild($input);
    }

    /**
     * Parses the raw time in the source zone, classifies the wall clock time
     * (DST finding) and rejects what PHP would silently normalize
     * — except for DST resolution (gap/overlap), which is accepted and
     * noted as platform behaviour. Throws on every problem — even when
     * apply() is called without a preceding validate().
     */
    private function parseAndBuild(mixed $input): Timestamp
    {
        if (!$input instanceof TimestampInput) {
            throw InvalidStageInputException::forStage($this->name(), TimestampInput::class, $input);
        }

        $zone = Timestamp::resolveZone($input->sourceZoneName);

        $parsed = DateTimeImmutable::createFromFormat($this->inputFormat, $input->rawTimestamp, $zone);
        if ($parsed === false) {
            throw new UnparseableTimestampException($input->rawTimestamp, $this->inputFormat);
        }

        $occurrence = $this->dstInspector->classify($input->rawTimestamp, $zone);

        if ($parsed->format($this->inputFormat) !== $input->rawTimestamp && $occurrence === WallClockOccurrence::Unique) {
            throw new UnparseableTimestampException(
                $input->rawTimestamp,
                $this->inputFormat,
                'würde normalisiert (Datumsüberlauf oder nicht-kanonische Schreibweise)',
            );
        }

        return new Timestamp($parsed, $input->rawTimestamp, $occurrence);
    }
}
