<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\ValueObject;

use App\TimeConversion\Domain\Enum\WallClockResolution;

/** Result of the WallClockResolver: the instant in the source zone and the choice that led to it. */
final readonly class ResolvedWallClock
{
    public function __construct(
        public \DateTimeImmutable $moment,
        public WallClockResolution $resolution,
    ) {}
}
