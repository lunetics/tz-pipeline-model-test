<?php

declare(strict_types=1);

namespace TzPipeline\Time;

use DateTimeImmutable;
use DateTimeZone;

/** Difference of the local calendar data of two instants (each in its own zone). */
final class CalendarDays
{
    private const int SECONDS_PER_DAY = 86_400;

    /** @return int e.g. +1 when $to locally already lies on the day after $from */
    public static function between(DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        return self::dayNumber($to) - self::dayNumber($from);
    }

    /** Running day number of the local date (days since 1970-01-01). */
    private static function dayNumber(DateTimeImmutable $time): int
    {
        $midnightUtc = (new DateTimeImmutable('@0'))
            ->setTimezone(new DateTimeZone('UTC'))
            ->setDate((int) $time->format('Y'), (int) $time->format('n'), (int) $time->format('j'));

        // Midnight is always an exact multiple of a day → intdiv is exact (also before 1970).
        return intdiv($midnightUtc->getTimestamp(), self::SECONDS_PER_DAY);
    }
}
