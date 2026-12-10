<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\Exception;

enum InvalidTimeZoneReason
{
    /** Kein kanonischer IANA-Name dieser tz-Datenbank (auch veraltete Aliase) und weder Offset noch Abkürzung. */
    case Unknown;

    /** Ein fester Offset wie "+02:00" kennt keine Umstellungsregeln (core/time: ein Offset ist keine Zone). */
    case OffsetIsNotAZone;

    /** Eine Abkürzung wie "CEST" benennt einen Offset, keine Zone mit Regeln. */
    case AbbreviationIsNotAZone;

    /** Ein IANA-Name in anderer Schreibweise ("europe/berlin", " Europe/Berlin"). */
    case NonCanonicalSpelling;
}
