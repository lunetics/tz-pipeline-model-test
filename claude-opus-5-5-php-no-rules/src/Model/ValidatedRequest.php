<?php

declare(strict_types=1);

namespace TzPipeline\Model;

use DateTimeImmutable;
use DateTimeZone;

/** Output of stage 1 / input of stage 2: unambiguous instant in zone A plus target zone. */
final readonly class ValidatedRequest
{
    public function __construct(
        public DateTimeImmutable $sourceTime,
        public DateTimeZone $targetZone,
        public LocalTimeKind $localTimeKind = LocalTimeKind::Unique,
    ) {
    }
}
