<?php

declare(strict_types=1);

namespace App\Timezone\Value;

/** Verified result; $dayShift = calendar days target zone minus source zone (date overflow). */
final readonly class VerifiedConversion
{
    public function __construct(
        public \DateTimeImmutable $source,
        public \DateTimeImmutable $target,
        public ZoneId $targetZone,
        public int $dayShift,
    ) {
    }
}
