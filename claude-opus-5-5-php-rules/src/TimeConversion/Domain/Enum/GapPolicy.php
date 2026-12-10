<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\Enum;

/**
 * Decision for a wall clock that does not exist because of a clock shift (DST gap,
 * core/time rule 7). The values are the spelling on the command line.
 */
enum GapPolicy: string
{
    /** Reject with NonexistentLocalTime; default, because guessing is no domain policy. */
    case Reject = 'reject';

    /** Shift forward by the length of the gap: 02:30 in the gap [02:00, 03:00) becomes 03:30. */
    case ShiftForward = 'shift-forward';
}
