<?php

declare(strict_types=1);

namespace TimePipeline\ValueObject;

use DateInvalidTimeZoneException;
use DateTimeImmutable;
use DateTimeZone;
use TimePipeline\Dst\WallClockOccurrence;
use TimePipeline\Exception\InvalidTimezoneException;

/**
 * An instant: DateTimeImmutable plus provenance of the input side —
 * the wall clock time as it was received ($originWallClock), and
 * its DST finding ($occurrence).
 *
 * Timestamps resulting from a conversion (toZone()) no longer carry
 * provenance: it belongs to the source, not to the target.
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
     * UTC epoch seconds. This is the invariant every
     * timezone conversion must preserve (checked in stage 3).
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

    /** Wall clock time of the instant in its own zone, "YYYY-MM-DD hh:mm:ss". */
    public function wallClock(): string
    {
        return $this->dateTime->format('Y-m-d H:i:s');
    }

    public function format(string $format): string
    {
        return $this->dateTime->format($format);
    }

    /**
     * The same instant, represented in another zone — a new
     * instance; the provenance stays with the source.
     */
    public function toZone(DateTimeZone|string $zone): self
    {
        return new self($this->dateTime->setTimezone(self::resolveZone($zone)));
    }

    /**
     * Resolves a zone name or a zone object into a DateTimeZone;
     * unknown names throw InvalidTimezoneException.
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
