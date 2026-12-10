<?php

declare(strict_types=1);

namespace TzPipeline\Model;

/**
 * Rohe, ungeprüfte Eingabe der Pipeline (Eingang von Stufe 1).
 *
 * Bewusst nur Strings: Die Validierung ist Aufgabe von Stufe 1, nicht des
 * Konstruktors – so kann jede fehlerhafte Eingabe überhaupt erst dargestellt
 * und als typisierter Fehler gemeldet werden.
 */
final readonly class ConversionRequest
{
    /**
     * @param string $localTime  Ortszeit in Zone A, Format "YYYY-MM-DDTHH:MM[:SS]" (ohne Offset)
     * @param string $sourceZone IANA-Zonenname von Zone A, z. B. "Europe/Berlin"
     * @param string $targetZone IANA-Zonenname von Zone B, z. B. "Asia/Tokyo"
     */
    public function __construct(
        public string $localTime,
        public string $sourceZone,
        public string $targetZone,
        public AmbiguityPolicy $ambiguityPolicy = AmbiguityPolicy::Reject,
    ) {
    }
}
