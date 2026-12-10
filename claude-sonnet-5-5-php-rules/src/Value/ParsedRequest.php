<?php

declare(strict_types=1);

namespace App\Timezone\Value;

/** Validated instant, carried in the named source zone. */
final readonly class ParsedRequest
{
    public function __construct(
        public \DateTimeImmutable $instant,
        public ZoneId $sourceZone,
        public ZoneId $targetZone,
    ) {
    }
}
