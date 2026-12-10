<?php

declare(strict_types=1);

namespace TimePipeline\ValueObject;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use TimePipeline\Dst\WallClockOccurrence;

/**
 * Endergebnis der Pipeline (Stufe 4): alles, was über die Umformung
 * sichtbar sein soll — Eingang, Zonen, Uhrzeiten, Offsets, Zeitpunkt,
 * DST-Befund und der formatierte Output.
 */
final class ConversionReport
{
    public function __construct(
        public readonly string $rawInput,
        public readonly string $sourceZoneName,
        public readonly string $targetZoneName,
        public readonly int $instant,
        public readonly string $sourceWallClock,
        public readonly string $targetWallClock,
        public readonly string $sourceOffset,
        public readonly string $targetOffset,
        public readonly WallClockOccurrence $occurrence,
        public readonly string $output,
    ) {
    }

    /**
     * Wanduhr-Differenz zwischen Ziel- und Quell-Uhrzeit als
     * DateInterval — z.B. 6 Std für Europe/Berlin 12:00 →
     * America/New_York 06:00 (invert == 1 heißt: Ziel liegt früher).
     */
    public function wallClockDelta(): DateInterval
    {
        $zone = new DateTimeZone('UTC');

        return (new DateTimeImmutable($this->sourceWallClock, $zone))
            ->diff(new DateTimeImmutable($this->targetWallClock, $zone));
    }

    /**
     * True, wenn PHP die eingegangene Wanduhrzeit aufgelöst hat, weil
     * sie in der Quell-Zone nicht (einmal) existiert — DST-Lücke oder
     * Mehrdeutigkeit. Bei kanonischen Eingaben ohne DST-Effekt: false.
     */
    public function wasWallClockResolved(): bool
    {
        return $this->rawInput !== $this->sourceWallClock;
    }
}
