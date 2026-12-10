<?php

declare(strict_types=1);

namespace App\Timezone\Value;

/** Unvalidated input at the trust boundary. */
final readonly class RawRequest
{
    public function __construct(
        public string $timestamp,
        public string $sourceZone,
        public string $targetZone,
    ) {
    }
}
