<?php

declare(strict_types=1);

namespace TimePipeline\ValueObject;

/**
 * Result of stage 2: the source timestamp, the same instant in
 * the target zone, and the name of the target zone.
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
