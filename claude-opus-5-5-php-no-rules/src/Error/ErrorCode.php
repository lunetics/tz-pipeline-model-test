<?php

declare(strict_types=1);

namespace TzPipeline\Error;

/**
 * Machine-readable error reason. Tests and callers branch on this,
 * not on the (human-readable, German) exception text.
 */
enum ErrorCode: string
{
    // Stage 1 – validate input
    case EmptyInput = 'EMPTY_INPUT';
    case MalformedTimestamp = 'MALFORMED_TIMESTAMP';
    case InvalidDateTime = 'INVALID_DATE_TIME';
    case UnknownTimeZone = 'UNKNOWN_TIME_ZONE';
    case NonexistentLocalTime = 'NONEXISTENT_LOCAL_TIME';
    case AmbiguousLocalTime = 'AMBIGUOUS_LOCAL_TIME';

    // Stages 2–4 – preconditions of the following stages
    case UnsupportedTimeZoneType = 'UNSUPPORTED_TIME_ZONE_TYPE';
    case YearOutOfRange = 'YEAR_OUT_OF_RANGE';

    // Stage 3 – verify result
    case InstantMismatch = 'INSTANT_MISMATCH';
    case TargetZoneMismatch = 'TARGET_ZONE_MISMATCH';
    case DayShiftMismatch = 'DAY_SHIFT_MISMATCH';
}
