<?php

declare(strict_types=1);

namespace TzPipeline\Error;

/**
 * Maschinenlesbarer Fehlergrund. Tests und Aufrufer verzweigen hierauf,
 * nicht auf den (menschenlesbaren, deutschsprachigen) Exception-Text.
 */
enum ErrorCode: string
{
    // Stufe 1 – Eingabe validieren
    case EmptyInput = 'EMPTY_INPUT';
    case MalformedTimestamp = 'MALFORMED_TIMESTAMP';
    case InvalidDateTime = 'INVALID_DATE_TIME';
    case UnknownTimeZone = 'UNKNOWN_TIME_ZONE';
    case NonexistentLocalTime = 'NONEXISTENT_LOCAL_TIME';
    case AmbiguousLocalTime = 'AMBIGUOUS_LOCAL_TIME';

    // Stufen 2–4 – Vorbedingungen der Folgestufen
    case UnsupportedTimeZoneType = 'UNSUPPORTED_TIME_ZONE_TYPE';
    case YearOutOfRange = 'YEAR_OUT_OF_RANGE';

    // Stufe 3 – Ergebnis prüfen
    case InstantMismatch = 'INSTANT_MISMATCH';
    case TargetZoneMismatch = 'TARGET_ZONE_MISMATCH';
    case DayShiftMismatch = 'DAY_SHIFT_MISMATCH';
}
