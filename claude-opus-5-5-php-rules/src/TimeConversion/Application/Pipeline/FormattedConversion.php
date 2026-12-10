<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline;

use App\TimeConversion\Domain\Enum\WallClockResolution;

/**
 * Ausgang von Stufe 4 und damit der Pipeline. Je Wert genau eine deklarierte Schreibweise (core/time Gebot 3):
 * Ortszeiten als RFC 9557 (RFC-3339-Zeitstempel mit Offset, dahinter der Zonenname in eckigen
 * Klammern), der instant für Maschinen als RFC 3339 in UTC mit "Z".
 */
final readonly class FormattedConversion
{
    // Flaches Ausgabe-DTO: jedes Feld ist ein eigener Ausgabewert, eine Gruppierung brächte nur Verschachtelung.
    // @mago-expect lint:excessive-parameter-list
    public function __construct(
        public string $requestedWallClock,
        public string $source,
        public string $target,
        public string $instantUtc,
        public int $calendarDayShift,
        public int $offsetDifferenceSeconds,
        public WallClockResolution $resolution,
    ) {}
}
