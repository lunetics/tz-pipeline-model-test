<?php

declare(strict_types=1);

namespace TzPipeline;

use DateTimeImmutable;
use DateTimeZone;

/** Resolves a local wall-clock time exactly to an instant — without silent shifting by PHP. */
final class LocalTimeResolver
{
    private const STAGE = 'validate-input';

    public function resolve(string $wallClock, DateTimeZone $zone): DateTimeImmutable
    {
        $utc = new DateTimeZone('UTC');
        $wall = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $wallClock, $utc);
        // Candidates: offsets shortly before and after the wall-clock time (covers any switch).
        $offsets = [
            $zone->getOffset($wall->modify('-1 day')),
            $zone->getOffset($wall->modify('+1 day')),
        ];
        $valid = [];
        foreach (array_unique($offsets) as $offset) {
            $instant = $wall->modify(sprintf('%+d seconds', -$offset));
            if ($zone->getOffset($instant) === $offset) {
                $valid[] = $instant;
            }
        }
        if ($valid === []) {
            throw new NonexistentLocalTimeException(
                self::STAGE,
                "Lokale Zeit $wallClock existiert in {$zone->getName()} nicht (Zeitumstellung)."
            );
        }
        if (count($valid) > 1) {
            throw new AmbiguousLocalTimeException(
                self::STAGE,
                "Lokale Zeit $wallClock ist in {$zone->getName()} mehrdeutig (Zeitumstellung)."
            );
        }
        return $valid[0]->setTimezone($zone);
    }
}
