<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\ValueObject;

use App\TimeConversion\Domain\Enum\WallClockResolution;

/** Ergebnis des WallClockResolver: der instant in der Quellzone und die Wahl, die zu ihm führte. */
final readonly class ResolvedWallClock
{
    public function __construct(
        public \DateTimeImmutable $moment,
        public WallClockResolution $resolution,
    ) {}
}
