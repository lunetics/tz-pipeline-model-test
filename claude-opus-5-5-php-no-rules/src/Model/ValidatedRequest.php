<?php

declare(strict_types=1);

namespace TzPipeline\Model;

use DateTimeImmutable;
use DateTimeZone;

/** Ausgang von Stufe 1 / Eingang von Stufe 2: eindeutiger Zeitpunkt in Zone A plus Zielzone. */
final readonly class ValidatedRequest
{
    public function __construct(
        public DateTimeImmutable $sourceTime,
        public DateTimeZone $targetZone,
        public LocalTimeKind $localTimeKind = LocalTimeKind::Unique,
    ) {
    }
}
