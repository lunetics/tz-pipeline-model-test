<?php

declare(strict_types=1);

namespace TimePipeline\ValueObject;

/**
 * Rohe Pipeline-Eingabe: ein Zeit-String plus der Name der Quell-Zone
 * (Zone A), in dem/der er gedeutet werden soll.
 */
final class TimestampInput
{
    public function __construct(
        public readonly string $rawTimestamp,
        public readonly string $sourceZoneName,
    ) {
    }
}
