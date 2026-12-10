<?php

declare(strict_types=1);

namespace App\Timezone\Value;

/** Derselbe instant, einmal in der Quell- und einmal in der Zielzone gelesen. */
final readonly class ConvertedInstant
{
    public function __construct(
        public \DateTimeImmutable $source,
        public \DateTimeImmutable $target,
        public ZoneId $targetZone,
    ) {
    }
}
