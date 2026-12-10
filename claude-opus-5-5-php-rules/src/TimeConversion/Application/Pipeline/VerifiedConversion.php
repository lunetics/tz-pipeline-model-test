<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline;

/** Output of stage 3: verified conversion plus calendar day shift and offset difference. */
final readonly class VerifiedConversion
{
    /**
     * @param int $calendarDayShift        Calendar days from source to target date (−1: previous day, +1: next day)
     * @param int $offsetDifferenceSeconds Offset of the target zone minus offset of the source zone, at this moment
     */
    public function __construct(
        public ConvertedTimestamp $converted,
        public int $calendarDayShift,
        public int $offsetDifferenceSeconds,
    ) {}
}
