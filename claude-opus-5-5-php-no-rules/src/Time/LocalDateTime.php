<?php

declare(strict_types=1);

namespace TzPipeline\Time;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Zonenlose Wanduhrzeit („was auf der Uhr steht“), sekundengenau.
 *
 * Der Konstruktor ist die einzige Stelle, an der Kalender- und Uhrzeitregeln
 * geprüft werden; ein ungültiger Wert (30. Februar, 24:00, Jahr 0) ist nicht
 * darstellbar. Schaltsekunden (:60) kennt PHP nicht – sie werden abgelehnt.
 */
final readonly class LocalDateTime
{
    /** DateTimeInterface::format()-Muster, das {@see self::toIsoString()} entspricht. */
    public const string ISO_FORMAT = 'Y-m-d\\TH:i:s';

    /** @throws InvalidArgumentException bei ungültigem Datum oder ungültiger Uhrzeit */
    public function __construct(
        public int $year,
        public int $month,
        public int $day,
        public int $hour,
        public int $minute,
        public int $second = 0,
    ) {
        if (!SupportedYears::containsYear($year)) {
            throw new InvalidArgumentException(sprintf('Jahr %d liegt außerhalb von %s.', $year, SupportedYears::describe()));
        }
        if ($month < 1 || $month > 12) {
            throw new InvalidArgumentException(sprintf('Monat %d existiert nicht (erlaubt: 01–12).', $month));
        }
        if (!checkdate($month, $day, $year)) {
            throw new InvalidArgumentException(sprintf('Tag %d existiert im Monat %02d/%04d nicht.', $day, $month, $year));
        }
        if ($hour < 0 || $hour > 23) {
            throw new InvalidArgumentException(sprintf('Stunde %d liegt außerhalb von 00–23.', $hour));
        }
        if ($minute < 0 || $minute > 59) {
            throw new InvalidArgumentException(sprintf('Minute %d liegt außerhalb von 00–59.', $minute));
        }
        if ($second < 0 || $second > 59) {
            throw new InvalidArgumentException(sprintf('Sekunde %d liegt außerhalb von 00–59 (Schaltsekunden werden nicht unterstützt).', $second));
        }
    }

    /** Kanonische Schreibweise, z. B. "2024-03-31T02:30:00". */
    public function toIsoString(): string
    {
        return sprintf(
            '%04d-%02d-%02dT%02d:%02d:%02d',
            $this->year,
            $this->month,
            $this->day,
            $this->hour,
            $this->minute,
            $this->second,
        );
    }

    /**
     * Die Wanduhrzeit so gelesen, als stünde sie in UTC – als Unix-Sekunden.
     * Hilfsgröße für die Auflösung: echter Zeitpunkt = dieser Wert − Offset.
     */
    public function secondsAsIfUtc(): int
    {
        return (new DateTimeImmutable('@0'))
            ->setTimezone(new DateTimeZone('UTC'))
            ->setDate($this->year, $this->month, $this->day)
            ->setTime($this->hour, $this->minute, $this->second)
            ->getTimestamp();
    }
}
