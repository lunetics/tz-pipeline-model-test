<?php

declare(strict_types=1);

namespace TzPipeline\Model;

/** Ausgang von Stufe 4 und damit Endergebnis der Pipeline. */
final readonly class ConversionReport
{
    public function __construct(
        public ZonedTimeView $source,
        public ZonedTimeView $target,
        public int $dayShift,
        public LocalTimeKind $localTimeKind,
        /** Menschenlesbare Zusammenfassung in einer Zeile. */
        public string $summary,
    ) {
    }
}
