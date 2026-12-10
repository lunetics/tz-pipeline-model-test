<?php

declare(strict_types=1);

namespace TimePipeline\ValueObject;

/**
 * Raw pipeline input: a time string plus the name of the source zone
 * (zone A) in which it is to be interpreted.
 */
final class TimestampInput
{
    public function __construct(
        public readonly string $rawTimestamp,
        public readonly string $sourceZoneName,
    ) {
    }
}
