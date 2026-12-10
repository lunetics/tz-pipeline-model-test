<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline;

/** Ausgang von Stufe 2: derselbe instant, dargestellt in der Zielzone. */
final readonly class ConvertedTimestamp
{
    public function __construct(
        public ValidatedRequest $validated,
        public \DateTimeImmutable $targetMoment,
    ) {}
}
