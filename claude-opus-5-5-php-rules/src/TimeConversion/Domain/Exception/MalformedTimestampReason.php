<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\Exception;

enum MalformedTimestampReason
{
    /** Not exactly YYYY-MM-DD HH:MM:SS (missing parts, missing leading zero, whitespace, free text). */
    case NotInFormat;

    /** Carries an offset or a zone; the zone comes exclusively from the zone argument. */
    case CarriesOffset;

    /** In format, but no calendar value: 2026-02-31, 24:00:00, 23:59:60, year 0000. */
    case InvalidCalendarValue;
}
