<?php

declare(strict_types=1);

namespace TzPipeline\Model;

/** Output of stage 4 and thus the final result of the pipeline. */
final readonly class ConversionReport
{
    public function __construct(
        public ZonedTimeView $source,
        public ZonedTimeView $target,
        public int $dayShift,
        public LocalTimeKind $localTimeKind,
        /** Human-readable one-line summary. */
        public string $summary,
    ) {
    }
}
