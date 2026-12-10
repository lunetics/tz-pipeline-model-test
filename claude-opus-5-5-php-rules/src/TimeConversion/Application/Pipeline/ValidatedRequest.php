<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline;

use App\TimeConversion\Domain\Enum\WallClockResolution;
use App\TimeConversion\Domain\ValueObject\IanaTimeZone;
use App\TimeConversion\Domain\ValueObject\LocalDateTime;

/** Ausgang von Stufe 1: geparste Werte und der instant, den die Ortszeit in der Quellzone bezeichnet. */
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
