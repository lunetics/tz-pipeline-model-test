<?php

declare(strict_types=1);

namespace App\Timezone\Value;

/** Ungeprüfte Eingabe an der Vertrauensgrenze. */
final readonly class RawRequest
{
    public function __construct(
        public string $timestamp,
        public string $sourceZone,
        public string $targetZone,
    ) {
    }
}
