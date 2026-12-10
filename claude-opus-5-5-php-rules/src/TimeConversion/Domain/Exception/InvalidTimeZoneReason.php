<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\Exception;

enum InvalidTimeZoneReason
{
    /** No canonical IANA name of this tz database (including outdated aliases), neither offset nor abbreviation. */
    case Unknown;

    /** A fixed offset like "+02:00" knows no transition rules (core/time: an offset is not a zone). */
    case OffsetIsNotAZone;

    /** An abbreviation like "CEST" names an offset, not a zone with rules. */
    case AbbreviationIsNotAZone;

    /** An IANA name in another spelling ("europe/berlin", " Europe/Berlin"). */
    case NonCanonicalSpelling;
}
