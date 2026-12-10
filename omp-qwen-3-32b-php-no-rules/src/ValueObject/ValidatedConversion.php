<?php

declare(strict_types=1);

namespace TimePipeline\ValueObject;

use TimePipeline\Dst\WallClockOccurrence;

/**
 * Ergebnis der Stufe 3: die geprüfte Umformung (Zeitpunkt bewahrt,
 * Ziel-Zone korrekt, Round-Trip stabil) plus der DST-Befund der
 * Eingabeseite.
 */
final class ValidatedConversion
{
    public function __construct(
        public readonly Timestamp $source,
        public readonly Timestamp $converted,
        public readonly int $instant,
        public readonly string $sourceZoneName,
        public readonly string $targetZoneName,
        public readonly WallClockOccurrence $occurrence,
    ) {
    }
}
