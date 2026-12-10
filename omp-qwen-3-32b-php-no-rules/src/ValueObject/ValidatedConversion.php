<?php

declare(strict_types=1);

namespace TimePipeline\ValueObject;

use TimePipeline\Dst\WallClockOccurrence;

/**
 * Result of stage 3: the verified conversion (instant preserved,
 * target zone correct, round-trip stable) plus the DST finding of the
 * input side.
 */
final class ValidatedConversion
{
    public function __construct(
        public readonly Timestamp $source,
        public readonly Timestamp $converted,
        public readonly int $instant,
        public readonly string $sourceZoneName,
        public readonly string $targetZoneName,
        public readonly WallClockOccurrence $occurrence,
    ) {
    }
}
