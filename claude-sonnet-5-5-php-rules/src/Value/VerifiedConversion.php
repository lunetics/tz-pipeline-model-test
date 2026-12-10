<?php

declare(strict_types=1);

namespace App\Timezone\Value;

/** Geprüftes Ergebnis; $dayShift = Kalendertage Zielzone minus Quellzone (Datumsüberlauf). */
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
