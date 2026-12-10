<?php

declare(strict_types=1);

namespace TimePipeline\ValueObject;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use TimePipeline\Dst\WallClockOccurrence;

/**
 * Final result of the pipeline (stage 4): everything that should be
 * visible about the conversion — input, zones, wall clock times, offsets,
 * instant, DST finding and the formatted output.
 */
final class ConversionReport
{
    public function __construct(
        public readonly string $rawInput,
        public readonly string $sourceZoneName,
        public readonly string $targetZoneName,
        public readonly int $instant,
        public readonly string $sourceWallClock,
        public readonly string $targetWallClock,
        public readonly string $sourceOffset,
        public readonly string $targetOffset,
        public readonly WallClockOccurrence $occurrence,
        public readonly string $output,
    ) {
    }

    /**
     * Wall clock difference between target and source wall clock time as
     * a DateInterval — e.g. 6 h for Europe/Berlin 12:00 →
     * America/New_York 06:00 (invert == 1 means: the target lies earlier).
     */
    public function wallClockDelta(): DateInterval
    {
        $zone = new DateTimeZone('UTC');

        return (new DateTimeImmutable($this->sourceWallClock, $zone))
            ->diff(new DateTimeImmutable($this->targetWallClock, $zone));
    }

    /**
     * True when PHP resolved the received wall clock time because
     * it does not (exactly once) exist in the source zone — a DST gap or
     * an ambiguity. For canonical inputs without a DST effect: false.
     */
    public function wasWallClockResolved(): bool
    {
        return $this->rawInput !== $this->sourceWallClock;
    }
}
