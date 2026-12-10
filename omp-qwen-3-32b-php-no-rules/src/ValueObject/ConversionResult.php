<?php

declare(strict_types=1);

namespace TimePipeline\ValueObject;

/**
 * Ergebnis der Stufe 2: der Quell-Zeitstempel, derselbe Zeitpunkt in
 * der Ziel-Zone, und der Name der Ziel-Zone.
 */
final class ConversionResult
{
    public function __construct(
        public readonly Timestamp $source,
        public readonly Timestamp $converted,
        public readonly string $targetZoneName,
    ) {
    }
}
