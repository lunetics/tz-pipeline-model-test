<?php

declare(strict_types=1);

namespace TimePipeline\ValueObject;

use DateInvalidTimeZoneException;
use DateTimeImmutable;
use DateTimeZone;
use TimePipeline\Dst\WallClockOccurrence;
use TimePipeline\Exception\InvalidTimezoneException;

/**
 * Ein Zeitpunkt: DateTimeImmutable plus Provenienz der Eingabeseite —
 * die Wanduhrzeit so, wie sie eingegangen ist ($originWallClock), und
 * ihr DST-Befund ($occurrence).
 *
 * Zeitstempel, die aus einer Umformung hervorgehen (toZone()), tragen
 * keine Provenienz mehr: Die gehört zur Quelle, nicht zum Ziel.
 */
final class Timestamp
{
    public function __construct(
        public readonly DateTimeImmutable $dateTime,
        public readonly ?string $originWallClock = null,
        public readonly WallClockOccurrence $occurrence = WallClockOccurrence::Unique,
    ) {
    }

    /**
     * UTC-Epoch-Sekunden. Das ist das Invariante, das jede
     * Zeitzonen-Umformung bewahren muss (Prüfung in Stufe 3).
     */
    public function epoch(): int
    {
        return $this->dateTime->getTimestamp();
    }

    public function zoneName(): string
    {
        return $this->dateTime->getTimezone()->getName();
    }

    public function zone(): DateTimeZone
    {
        return $this->dateTime->getTimezone();
    }

    /** Wanduhrzeit des Zeitpunkts in seiner eigenen Zone, "JJJJ-MM-TT hh:mm:ss". */
    public function wallClock(): string
    {
        return $this->dateTime->format('Y-m-d H:i:s');
    }

    public function format(string $format): string
    {
        return $this->dateTime->format($format);
    }

    /**
     * Derselbe Zeitpunkt, in einer anderen Zone dargestellt — neue
     * Instanz; die Provenienz bleibt bei der Quelle.
     */
    public function toZone(DateTimeZone|string $zone): self
    {
        return new self($this->dateTime->setTimezone(self::resolveZone($zone)));
    }

    /**
     * Lösen einen Zonen-Namen oder ein Zonen-Objekt in eine DateTimeZone
     * auf; unbekannte Namen werfen InvalidTimezoneException.
     */
    public static function resolveZone(DateTimeZone|string $zone): DateTimeZone
    {
        if ($zone instanceof DateTimeZone) {
            return $zone;
        }

        try {
            return new DateTimeZone($zone);
        } catch (DateInvalidTimeZoneException) {
            throw new InvalidTimezoneException($zone);
        }
    }
}
