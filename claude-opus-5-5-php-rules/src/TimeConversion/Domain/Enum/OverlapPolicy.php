<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\Enum;

/**
 * Decision for a wall clock that exists twice because of a clock rewind (DST overlap,
 * core/time rule 7). The values are the spelling on the command line.
 */
enum OverlapPolicy: string
{
    /** Reject with AmbiguousLocalTime; default, because guessing is no domain policy. */
    case Reject = 'reject';

    /** The first instance, i.e. still with the offset before the rewind (usually daylight saving). */
    case Earlier = 'earlier';

    /** The second instance, i.e. already with the offset after the rewind (usually standard time). */
    case Later = 'later';
}
