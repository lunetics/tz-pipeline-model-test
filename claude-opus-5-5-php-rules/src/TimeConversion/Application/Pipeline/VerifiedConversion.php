<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline;

/** Ausgang von Stufe 3: geprüfte Umrechnung samt Datumswechsel und Offset-Abstand. */
final readonly class VerifiedConversion
{
    /**
     * @param int $calendarDayShift        Kalendertage vom Quell- zum Zieldatum (−1: Vortag, +1: Folgetag)
     * @param int $offsetDifferenceSeconds Offset der Zielzone minus Offset der Quellzone, in diesem Moment
     */
    public function __construct(
        public ConvertedTimestamp $converted,
        public int $calendarDayShift,
        public int $offsetDifferenceSeconds,
    ) {}
}
