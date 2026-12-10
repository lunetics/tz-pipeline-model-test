<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline;

use App\TimeConversion\Domain\Enum\GapPolicy;
use App\TimeConversion\Domain\Enum\OverlapPolicy;

/**
 * Eingang der Pipeline, roh wie von außen geliefert. Geprüft wird erst in Stufe 1.
 * Die Politiken haben eine Voreinstellung, weil ihr Fehlen erlaubt ist: "abweisen" ist der Vertrag.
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
