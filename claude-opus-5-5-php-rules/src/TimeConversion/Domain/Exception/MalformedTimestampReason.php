<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\Exception;

enum MalformedTimestampReason
{
    /** Nicht exakt YYYY-MM-DD HH:MM:SS (fehlende Teile, fehlende führende Null, Leerraum, Freitext). */
    case NotInFormat;

    /** Trägt einen Offset oder eine Zone; die Zone kommt ausschließlich aus dem Zonen-Argument. */
    case CarriesOffset;

    /** Im Format, aber kein Kalenderwert: 2026-02-31, 24:00:00, 23:59:60, Jahr 0000. */
    case InvalidCalendarValue;
}
