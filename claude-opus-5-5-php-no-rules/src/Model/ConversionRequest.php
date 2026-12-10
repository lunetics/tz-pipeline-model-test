<?php

declare(strict_types=1);

namespace TzPipeline\Model;

/**
 * Raw, unvalidated pipeline input (input of stage 1).
 *
 * Deliberately only strings: validation is stage 1's job, not the
 * constructor's – that way any faulty input can even be represented and
 * reported as a typed error.
 */
final readonly class ConversionRequest
{
    /**
     * @param string $localTime  local time in zone A, format "YYYY-MM-DDTHH:MM[:SS]" (without offset)
     * @param string $sourceZone IANA zone name of zone A, e.g. "Europe/Berlin"
     * @param string $targetZone IANA zone name of zone B, e.g. "Asia/Tokyo"
     */
    public function __construct(
        public string $localTime,
        public string $sourceZone,
        public string $targetZone,
        public AmbiguityPolicy $ambiguityPolicy = AmbiguityPolicy::Reject,
    ) {
    }
}
