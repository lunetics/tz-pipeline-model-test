<?php

declare(strict_types=1);

namespace TzPipeline\Model;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Ausgang von Stufe 2 / Eingang von Stufe 3: das (noch ungeprüfte)
 * Umrechnungsergebnis samt der angeforderten Zielzone, gegen die Stufe 3 prüft.
 */
final readonly class ConvertedTime
{
    /**
     * @param int $dayShift Differenz der Kalenderdaten Ziel − Quelle in Tagen
     *                      (−1 = Vortag, 0 = gleicher Tag, +1 = Folgetag; maximal ±2)
     */
    public function __construct(
        public DateTimeImmutable $sourceTime,
        public DateTimeImmutable $targetTime,
        public DateTimeZone $requestedTargetZone,
        public int $dayShift,
        public LocalTimeKind $localTimeKind = LocalTimeKind::Unique,
    ) {
    }
}
