<?php

declare(strict_types=1);

namespace App\Timezone\Value;

/** The same instant, read once in the source zone and once in the target zone. */
final readonly class ConvertedInstant
{
    public function __construct(
        public \DateTimeImmutable $source,
        public \DateTimeImmutable $target,
        public ZoneId $targetZone,
    ) {
    }
}
