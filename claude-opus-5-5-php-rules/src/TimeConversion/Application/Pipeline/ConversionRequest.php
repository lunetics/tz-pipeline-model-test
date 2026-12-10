<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline;

use App\TimeConversion\Domain\Enum\GapPolicy;
use App\TimeConversion\Domain\Enum\OverlapPolicy;

/**
 * Pipeline input, raw as delivered from outside. Checked only in stage 1.
 * The policies have a default because their absence is allowed: "reject" is the contract.
 */
final readonly class ConversionRequest
{
    public function __construct(
        public string $timestamp,
        public string $sourceZone,
        public string $targetZone,
        public GapPolicy $gapPolicy = GapPolicy::Reject,
        public OverlapPolicy $overlapPolicy = OverlapPolicy::Reject,
    ) {}
}
