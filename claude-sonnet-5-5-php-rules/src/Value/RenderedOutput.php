<?php

declare(strict_types=1);

namespace App\Timezone\Value;

/** Ausgabe: menschenlesbar in der Zielzone (Offset + Zonenname) und maschinell als UTC mit Z. */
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
