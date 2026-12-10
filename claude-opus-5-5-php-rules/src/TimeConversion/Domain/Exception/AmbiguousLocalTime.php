<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\Exception;

use App\TimeConversion\Domain\ValueObject\IanaTimeZone;
use App\TimeConversion\Domain\ValueObject\LocalDateTime;

/** The wall clock occurs twice in the source zone (DST overlap) and OverlapPolicy::Reject applies. */
final class AmbiguousLocalTime extends InvalidInput
{
    public function __construct(
        public readonly LocalDateTime $wallClock,
        public readonly IanaTimeZone $zone,
        public readonly \DateTimeImmutable $earlier,
        public readonly \DateTimeImmutable $later,
    ) {
        parent::__construct(sprintf(
            'Ortszeit %s kommt in %s zweimal vor: %s (früher) und %s (später). '
            . 'Mit --overlap=earlier oder --overlap=later wird ausdrücklich gewählt.',
            $wallClock,
            $zone,
            $earlier->format(\DateTimeInterface::RFC3339),
            $later->format(\DateTimeInterface::RFC3339),
        ));
    }
}
