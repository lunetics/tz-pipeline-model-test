<?php

declare(strict_types=1);

namespace TzPipeline\Model;

/**
 * Wie eine mehrdeutige Ortszeit (Rückstellung der Uhr, z. B. 02:30 am letzten
 * Oktobersonntag in Europe/Berlin existiert zweimal) behandelt wird.
 *
 * Standard ist {@see self::Reject}: die Pipeline entscheidet nicht still,
 * sondern verlangt eine explizite Wahl.
 */
enum AmbiguityPolicy: string
{
    /** Mehrdeutigkeit ist ein Fehler (AMBIGUOUS_LOCAL_TIME). */
    case Reject = 'reject';
    /** Den früheren Zeitpunkt wählen (noch Sommerzeit / alter Offset). */
    case Earlier = 'earlier';
    /** Den späteren Zeitpunkt wählen (schon Normalzeit / neuer Offset). */
    case Later = 'later';
}
