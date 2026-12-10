<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline;

/** Output of stage 2: the same instant, displayed in the target zone. */
final readonly class ConvertedTimestamp
{
    public function __construct(
        public ValidatedRequest $validated,
        public \DateTimeImmutable $targetMoment,
    ) {}
}
