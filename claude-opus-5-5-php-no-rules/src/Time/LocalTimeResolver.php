<?php

declare(strict_types=1);

namespace TzPipeline\Time;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/**
 * Maps a wall-clock time in a zone onto ALL matching instants.
 *
 *  - 0 hits: the local time does not exist (gap, e.g. the start of daylight
 *    saving 02:00→03:00 or the skipped 30.12.2011 in Pacific/Apia)
 *  - 1 hit: unambiguous
 *  - 2 hits: ambiguous (the clocks go back)
 *
 * Procedure: all offsets the zone takes around the local time are collected;
 * for each offset the candidate "wall clock − offset" is formed and kept only
 * if it actually shows exactly this wall clock again in the zone. The logic
 * therefore does not hang on PHP's implicit correction (gap → shift forward,
 * ambiguity → pick one variant) and also works for 30-minute transitions
 * (Australia/Lord_Howe).
 */
final class LocalTimeResolver
{
    /** Larger than any possible offset difference (−12 h … +14 h = 26 h). */
    private const int SEARCH_WINDOW_SECONDS = 2 * 86_400;

    /** @return list<DateTimeImmutable> ascending by instant, each in $zone */
    public function resolve(LocalDateTime $local, DateTimeZone $zone): array
    {
        $wallSeconds = $local->secondsAsIfUtc();
        $expected = $local->toIsoString();

        $candidates = [];
        foreach ($this->offsetsAround($wallSeconds, $zone) as $offset) {
            $instant = $wallSeconds - $offset;
            $inZone = (new DateTimeImmutable('@' . $instant))->setTimezone($zone);
            if ($inZone->format(LocalDateTime::ISO_FORMAT) === $expected) {
                $candidates[$instant] = $inZone;
            }
        }
        ksort($candidates);

        return array_values($candidates);
    }

    /** @return list<int> all UTC offsets (seconds) the zone takes within the search window */
    private function offsetsAround(int $wallSeconds, DateTimeZone $zone): array
    {
        $transitions = $zone->getTransitions(
            $wallSeconds - self::SEARCH_WINDOW_SECONDS,
            $wallSeconds + self::SEARCH_WINDOW_SECONDS,
        );
        if ($transitions === false || $transitions === []) {
            throw new RuntimeException(sprintf('Keine Übergangsdaten für Zeitzone "%s" verfügbar.', $zone->getName()));
        }

        return array_values(array_unique(array_map(
            static fn (array $transition): int => $transition['offset'],
            $transitions,
        )));
    }
}
