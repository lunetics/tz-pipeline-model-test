<?php

declare(strict_types=1);

namespace TimePipeline\Dst;

use DateTimeImmutable;
use DateTimeZone;
use TimePipeline\Exception\UnparseableTimestampException;

/**
 * Inspects how often a wall clock time (without zone) actually occurs on
 * a date in a particular time zone — the DST finding of the
 * pipeline.
 *
 * Method (PHP standard library only):
 *  - The wall clock time is parsed once as UTC ("wall clock epoch") and
 *    once anchored in the target zone; around the anchor ±72 h are set
 *    as the search window for DateTimeZone::getTransitions().
 *  - getTransitions() returns the state at the start of the window plus all
 *    transitions in the window. When consecutive entries are paired, each
 *    offset change marks a transition at the later entry
 *    (offsetBefore = offset of the earlier entry).
 *  - Fall-back (offsetBefore > offsetAfter): wall clock times in
 *    the interval [T + offsetAfter, T + offsetBefore) occur twice
 *    (DST end) → Ambiguous.
 *  - Spring-forward (offsetBefore < offsetAfter): wall clock times in
 *    the interval [T + offsetBefore, T + offsetAfter) do not exist
 *    (DST start) → Nonexistent.
 *  - Everything else → Unique.
 *
 * All interval bounds are "wall clock epochs": transition epoch plus
 * offset, or the wall clock time parsed in UTC — directly comparable that way.
 */
final class DstInspector
{
    /** Search window around the anchor; real DST transitions are further apart. */
    private const WINDOW_SECONDS = 72 * 3600;

    public function __construct(private readonly string $format = 'Y-m-d H:i:s')
    {
    }

    /**
     * @throws UnparseableTimestampException when the wall clock time does not fit the format.
     */
    public function classify(string $wallClock, DateTimeZone $zone): WallClockOccurrence
    {
        $wallEpoch = $this->parseInZone($wallClock, new DateTimeZone('UTC'))->getTimestamp();
        $anchor = $this->parseInZone($wallClock, $zone);

        $transitions = $zone->getTransitions(
            $anchor->getTimestamp() - self::WINDOW_SECONDS,
            $anchor->getTimestamp() + self::WINDOW_SECONDS,
        );

        $count = count($transitions);
        for ($i = 1; $i < $count; $i++) {
            $offsetBefore = $transitions[$i - 1]['offset'];
            $offsetAfter = $transitions[$i]['offset'];
            if ($offsetBefore === $offsetAfter) {
                continue;
            }

            $transitionEpoch = $transitions[$i]['ts'];

            if ($offsetBefore > $offsetAfter) {
                // Clock set back: this wall-clock interval exists twice.
                if ($wallEpoch >= $transitionEpoch + $offsetAfter && $wallEpoch < $transitionEpoch + $offsetBefore) {
                    return WallClockOccurrence::Ambiguous;
                }
            } else {
                // Clock set forward: this wall-clock interval does not exist.
                if ($wallEpoch >= $transitionEpoch + $offsetBefore && $wallEpoch < $transitionEpoch + $offsetAfter) {
                    return WallClockOccurrence::Nonexistent;
                }
            }
        }

        return WallClockOccurrence::Unique;
    }

    private function parseInZone(string $wallClock, DateTimeZone $zone): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat($this->format, $wallClock, $zone);
        if ($parsed === false) {
            throw new UnparseableTimestampException($wallClock, $this->format, 'DST-Prüfung: Uhrzeit nicht parsbar');
        }

        return $parsed;
    }
}
