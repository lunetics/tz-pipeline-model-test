<?php

declare(strict_types=1);

namespace TzPipeline;

use DateTimeImmutable;
use DateTimeZone;

/** Raw, unvalidated input. */
final readonly class RawRequest
{
    public function __construct(
        public string $timestamp,
        public string $sourceZone,
        public string $targetZone,
    ) {}
}

/** Validated input: unambiguous instant in zone A plus target zone. */
final readonly class ValidatedRequest
{
    public function __construct(
        public DateTimeImmutable $source,
        public DateTimeZone $targetZone,
    ) {}
}

/** Converted instant. */
final readonly class Conversion
{
    public function __construct(
        public DateTimeImmutable $source,
        public DateTimeImmutable $target,
    ) {}

    /** Calendar-day difference target minus source (local dates), e.g. +1 at midnight overflow. */
    public function dayShift(): int
    {
        $a = new DateTimeImmutable($this->source->format('Y-m-d'), new \DateTimeZone('UTC'));
        $b = new DateTimeImmutable($this->target->format('Y-m-d'), new \DateTimeZone('UTC'));
        return (int) $a->diff($b)->format('%r%a');
    }
}

/** Final result of the pipeline. */
final readonly class ConversionResult
{
    public function __construct(
        public string $text,
        public string $isoTarget,
        public int $dayShift,
    ) {}
}
