<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\ValueObject;

/**
 * A wall-clock time without zone and without offset: date and time, as a clock shows it.
 * No instant (core/time §Arten): only together with an IanaTimeZone does the
 * WallClockResolver turn it into a moment on the time axis. From text it is created in the LocalDateTimeParser.
 */
final readonly class LocalDateTime implements \Stringable
{
    /** RFC 3339 allows only four-digit years; checkdate() does not know year 0000. */
    public const int MIN_YEAR = 1;
    public const int MAX_YEAR = 9999;

    // Six calendar fields are the natural decomposition of a wall-clock time.
    // @mago-expect lint:excessive-parameter-list
    private function __construct(
        public int $year,
        public int $month,
        public int $day,
        public int $hour,
        public int $minute,
        public int $second,
    ) {
        if ($year < self::MIN_YEAR || $year > self::MAX_YEAR) {
            throw new \InvalidArgumentException(sprintf(
                'Jahr %d liegt außerhalb von %d bis %d.',
                $year,
                self::MIN_YEAR,
                self::MAX_YEAR,
            ));
        }
        if (!checkdate($month, $day, $year)) {
            throw new \InvalidArgumentException(sprintf('%04d-%02d-%02d ist kein Kalenderdatum.', $year, $month, $day));
        }
        if (!self::isTimeOfDay($hour, $minute, $second)) {
            throw new \InvalidArgumentException(sprintf('%02d:%02d:%02d ist keine Uhrzeit.', $hour, $minute, $second));
        }
    }

    // Six calendar fields are the natural decomposition of a wall-clock time; call with named arguments.
    // @mago-expect lint:excessive-parameter-list
    public static function of(int $year, int $month, int $day, int $hour, int $minute, int $second): self
    {
        return new self($year, $month, $day, $hour, $minute, $second);
    }

    /** The wall-clock time the moment shows in its own zone. */
    public static function ofMoment(\DateTimeImmutable $moment): self
    {
        return new self(
            year: (int) $moment->format('Y'),
            month: (int) $moment->format('n'),
            day: (int) $moment->format('j'),
            hour: (int) $moment->format('G'),
            minute: (int) $moment->format('i'),
            second: (int) $moment->format('s'),
        );
    }

    /** Inverse of wallClockSeconds(). */
    public static function fromWallClockSeconds(int $seconds): self
    {
        return self::ofMoment(new \DateTimeImmutable('@' . $seconds));
    }

    /**
     * Seconds of this wall-clock time on a zoneless scale from 1970-01-01 00:00:00, counted like UTC.
     * A number for calendar arithmetic, no instant: only an offset makes it a point in time.
     */
    public function wallClockSeconds(): int
    {
        // The carrier "@0" has offset +00:00 without transition rules; no day there is 23 or 25 hours long.
        return (new \DateTimeImmutable('@0'))
            ->setDate($this->year, $this->month, $this->day)
            ->setTime($this->hour, $this->minute, $this->second)
            ->getTimestamp();
    }

    public function isAfter(self $other): bool
    {
        return $this->wallClockSeconds() > $other->wallClockSeconds();
    }

    public function equals(self $other): bool
    {
        return $this->toString() === $other->toString();
    }

    public function toString(): string
    {
        return sprintf(
            '%04d-%02d-%02d %02d:%02d:%02d',
            $this->year,
            $this->month,
            $this->day,
            $this->hour,
            $this->minute,
            $this->second,
        );
    }

    #[\Override]
    public function __toString(): string
    {
        return $this->toString();
    }

    /** Without leap second (PHP knows none) and without 24:00 – that is 00:00 of the next day. */
    private static function isTimeOfDay(int $hour, int $minute, int $second): bool
    {
        return $hour >= 0 && $hour <= 23 && $minute >= 0 && $minute <= 59 && $second >= 0 && $second <= 59;
    }
}
