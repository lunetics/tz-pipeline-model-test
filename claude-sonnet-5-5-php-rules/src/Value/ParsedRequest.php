<?php

declare(strict_types=1);

namespace App\Timezone\Value;

/** Geprüfter instant, getragen in der benannten Quellzone. */
final readonly class ParsedRequest
{
    public function __construct(
        public \DateTimeImmutable $instant,
        public ZoneId $sourceZone,
        public ZoneId $targetZone,
    ) {
    }
}
