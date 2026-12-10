<?php

declare(strict_types=1);

namespace TzPipeline\Model;

use DateTimeImmutable;

/** Ausgang von Stufe 3 / Eingang von Stufe 4: geprüftes Umrechnungsergebnis. */
final readonly class VerifiedConversion
{
    public function __construct(
        public DateTimeImmutable $sourceTime,
        public DateTimeImmutable $targetTime,
        public int $dayShift,
        public LocalTimeKind $localTimeKind = LocalTimeKind::Unique,
    ) {
    }
}
