<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\Exception;

use App\TimeConversion\Domain\ValueObject\IanaTimeZone;
use App\TimeConversion\Domain\ValueObject\LocalDateTime;

/** The wall clock falls into a gap of the source zone (DST gap) and GapPolicy::Reject applies. */
final class NonexistentLocalTime extends InvalidInput
{
    /**
     * @param LocalDateTime $gapStart first wall clock that does not exist
     * @param LocalDateTime $gapEnd   first wall clock after the gap (half-open: [gapStart, gapEnd))
     */
    public function __construct(
        public readonly LocalDateTime $wallClock,
        public readonly IanaTimeZone $zone,
        public readonly LocalDateTime $gapStart,
        public readonly LocalDateTime $gapEnd,
    ) {
        parent::__construct(sprintf(
            'Ortszeit %s existiert in %s nicht: Die Uhr springt dort von %s auf %s (Lücke [%s, %s)). '
            . 'Mit --gap=shift-forward wird um die Länge der Lücke vorwärts verschoben.',
            $wallClock,
            $zone,
            $gapStart,
            $gapEnd,
            $gapStart,
            $gapEnd,
        ));
    }
}
