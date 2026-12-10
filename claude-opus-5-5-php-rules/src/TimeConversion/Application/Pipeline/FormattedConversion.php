<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline;

use App\TimeConversion\Domain\Enum\WallClockResolution;

/**
 * Output of stage 4 and thus of the pipeline. Exactly one declared notation per value (core/time rule 3):
 * wall clocks as RFC 9557 (RFC-3339 timestamp with offset, followed by the zone name in square
 * brackets), the instant for machines as RFC 3339 in UTC with "Z".
 */
final readonly class FormattedConversion
{
    // Flat output DTO: every field is its own output value; a grouping would only add nesting.
    // @mago-expect lint:excessive-parameter-list
    public function __construct(
        public string $requestedWallClock,
        public string $source,
        public string $target,
        public string $instantUtc,
        public int $calendarDayShift,
        public int $offsetDifferenceSeconds,
        public WallClockResolution $resolution,
    ) {}
}
