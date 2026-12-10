<?php

declare(strict_types=1);

namespace TzPipeline\Model;

/**
 * How an ambiguous local time is handled (the clocks go back, e.g. 02:30 on
 * the last Sunday of October exists twice in Europe/Berlin).
 *
 * The default is {@see self::Reject}: the pipeline does not decide silently
 * but demands an explicit choice.
 */
enum AmbiguityPolicy: string
{
    /** Ambiguity is an error (AMBIGUOUS_LOCAL_TIME). */
    case Reject = 'reject';
    /** Choose the earlier instant (still daylight saving / old offset). */
    case Earlier = 'earlier';
    /** Choose the later instant (already standard time / new offset). */
    case Later = 'later';
}
