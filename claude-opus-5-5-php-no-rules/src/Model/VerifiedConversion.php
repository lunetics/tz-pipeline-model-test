<?php

declare(strict_types=1);

namespace TzPipeline\Model;

use DateTimeImmutable;

/** Output of stage 3 / input of stage 4: verified conversion result. */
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
