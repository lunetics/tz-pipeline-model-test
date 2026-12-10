<?php

declare(strict_types=1);

namespace TzPipeline\Time;

use DateTimeImmutable;
use DateTimeZone;

/** Differenz der lokalen Kalenderdaten zweier Zeitpunkte (je in ihrer eigenen Zone). */
final class CalendarDays
{
    private const int SECONDS_PER_DAY = 86_400;

    /** @return int z. B. +1, wenn $to lokal bereits am Folgetag von $from liegt */
    public static function between(DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        return self::dayNumber($to) - self::dayNumber($from);
    }

    /** Fortlaufende Tagesnummer des lokalen Datums (Tage seit 1970-01-01). */
    private static function dayNumber(DateTimeImmutable $time): int
    {
        $midnightUtc = (new DateTimeImmutable('@0'))
            ->setTimezone(new DateTimeZone('UTC'))
            ->setDate((int) $time->format('Y'), (int) $time->format('n'), (int) $time->format('j'));

        // Mitternacht ist immer ein exaktes Vielfaches eines Tages → intdiv ist exakt (auch vor 1970).
        return intdiv($midnightUtc->getTimestamp(), self::SECONDS_PER_DAY);
    }
}
