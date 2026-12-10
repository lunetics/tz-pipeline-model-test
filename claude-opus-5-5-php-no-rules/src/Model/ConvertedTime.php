<?php

declare(strict_types=1);

namespace TzPipeline\Model;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Output of stage 2 / input of stage 3: the (not yet checked)
 * conversion result together with the requested target zone, against
 * which stage 3 checks.
 */
final readonly class ConvertedTime
{
    /**
     * @param int $dayShift difference of the calendar dates target − source in days
     *                      (−1 = previous day, 0 = same day, +1 = next day; at most ±2)
     */
    public function __construct(
        public DateTimeImmutable $sourceTime,
        public DateTimeImmutable $targetTime,
        public DateTimeZone $requestedTargetZone,
        public int $dayShift,
        public LocalTimeKind $localTimeKind = LocalTimeKind::Unique,
    ) {
    }
}
