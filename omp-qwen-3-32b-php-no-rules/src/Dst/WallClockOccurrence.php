<?php

declare(strict_types=1);

namespace TimePipeline\Dst;

/**
 * How often a wall clock time actually occurs on a date in a time zone
 * — the DST finding of the pipeline.
 */
enum WallClockOccurrence: string
{
    /** The wall clock time occurs exactly once (the normal case). */
    case Unique = 'unique';

    /**
     * The wall clock time occurs twice (DST end / fall-back).
     * PHP picks one of the two instants — which one, is in the report.
     */
    case Ambiguous = 'ambiguous';

    /**
     * The wall clock time does not occur at all (DST start / spring-forward):
     * PHP shifted it to the first existing time after it.
     */
    case Nonexistent = 'nonexistent';
}
