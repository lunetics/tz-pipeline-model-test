<?php

declare(strict_types=1);

namespace App\Timezone\Value;

/** Output: human-readable in the target zone (offset + zone name) and machine-readable as UTC with Z. */
final readonly class RenderedOutput
{
    public function __construct(
        public string $localTime,
        public string $zone,
        public string $instantUtc,
        public int $dayShift,
    ) {
    }

    public function toText(): string
    {
        return sprintf(
            '%s [%s] (UTC %s, Tagesverschiebung %+d)',
            $this->localTime,
            $this->zone,
            $this->instantUtc,
            $this->dayShift,
        );
    }
}
