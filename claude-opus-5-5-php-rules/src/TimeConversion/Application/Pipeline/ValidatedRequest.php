<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline;

use App\TimeConversion\Domain\Enum\WallClockResolution;
use App\TimeConversion\Domain\ValueObject\IanaTimeZone;
use App\TimeConversion\Domain\ValueObject\LocalDateTime;

/** Output of stage 1: parsed values and the instant the wall clock in the source zone denotes. */
final readonly class ValidatedRequest
{
    public function __construct(
        public LocalDateTime $requestedWallClock,
        public IanaTimeZone $sourceZone,
        public IanaTimeZone $targetZone,
        public \DateTimeImmutable $sourceMoment,
        public WallClockResolution $resolution,
    ) {}
}
