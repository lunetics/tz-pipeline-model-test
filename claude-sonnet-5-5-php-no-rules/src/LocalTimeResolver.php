<?php

declare(strict_types=1);

namespace TzPipeline;

use DateTimeImmutable;
use DateTimeZone;

/** Löst eine lokale Wanduhrzeit exakt zu einem Zeitpunkt auf – ohne stilles Verschieben durch PHP. */
final class LocalTimeResolver
{
    private const STAGE = 'validate-input';

    public function resolve(string $wallClock, DateTimeZone $zone): DateTimeImmutable
    {
        $utc = new DateTimeZone('UTC');
        $wall = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $wallClock, $utc);
        // Kandidaten: Offsets kurz vor und nach der Wanduhrzeit (deckt jede Umstellung ab).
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
