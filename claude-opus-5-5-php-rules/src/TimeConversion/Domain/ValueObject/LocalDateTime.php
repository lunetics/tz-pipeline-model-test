<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\ValueObject;

/**
 * Eine wall-clock time ohne Zone und ohne Offset: Datum und Uhrzeit, wie eine Uhr sie zeigt.
 * Kein instant (core/time §Arten): Erst zusammen mit einer IanaTimeZone wird über den
 * WallClockResolver daraus ein Moment auf der Zeitachse. Aus Text entsteht sie im LocalDateTimeParser.
 */
final readonly class LocalDateTime implements \Stringable
{
    /** RFC 3339 erlaubt nur vierstellige Jahre; Jahr 0000 kennt checkdate() nicht. */
    public const int MIN_YEAR = 1;
    public const int MAX_YEAR = 9999;

    // Sechs Kalenderfelder sind die natürliche Zerlegung einer wall-clock time.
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

    // Sechs Kalenderfelder sind die natürliche Zerlegung einer wall-clock time; benannt aufrufen.
    // @mago-expect lint:excessive-parameter-list
    public static function of(int $year, int $month, int $day, int $hour, int $minute, int $second): self
    {
        return new self($year, $month, $day, $hour, $minute, $second);
    }

    /** Die wall-clock time, die der Moment in seiner eigenen Zone zeigt. */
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

    /** Umkehrung von wallClockSeconds(). */
    public static function fromWallClockSeconds(int $seconds): self
    {
        return self::ofMoment(new \DateTimeImmutable('@' . $seconds));
    }

    /**
     * Sekunden dieser wall-clock time auf einer zonenlosen Skala ab 1970-01-01 00:00:00, gezählt wie UTC.
     * Eine Zahl für Kalenderarithmetik, kein instant: Erst ein Offset macht daraus einen Zeitpunkt.
     */
    public function wallClockSeconds(): int
    {
        // Der Träger "@0" hat Offset +00:00 ohne Umstellungsregeln; kein Tag ist dort 23 oder 25 Stunden lang.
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

    /** Ohne Schaltsekunde (PHP kennt keine) und ohne 24:00 – das ist 00:00 des Folgetags. */
    private static function isTimeOfDay(int $hour, int $minute, int $second): bool
    {
        return $hour >= 0 && $hour <= 23 && $minute >= 0 && $minute <= 59 && $second >= 0 && $second <= 59;
    }
}
