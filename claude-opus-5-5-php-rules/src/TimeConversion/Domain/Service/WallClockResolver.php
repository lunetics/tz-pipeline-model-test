<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\Service;

use App\TimeConversion\Domain\Enum\GapPolicy;
use App\TimeConversion\Domain\Enum\OverlapPolicy;
use App\TimeConversion\Domain\Enum\WallClockResolution;
use App\TimeConversion\Domain\Exception\AmbiguousLocalTime;
use App\TimeConversion\Domain\Exception\NonexistentLocalTime;
use App\TimeConversion\Domain\ValueObject\IanaTimeZone;
use App\TimeConversion\Domain\ValueObject\LocalDateTime;
use App\TimeConversion\Domain\ValueObject\ResolvedWallClock;

/**
 * Maps a wall-clock time in an IANA zone onto exactly one instant. DST gap and DST overlap are
 * decided expressly by the passed policy (core/time rule 7), never by the PHP parser's default:
 * the constructor, setTime() and modify() choose differently there.
 *
 * Procedure: for every offset period of the zone around the wall clock the instant
 * "wall clock minus offset" is formed; it is valid only if it lies within its own period.
 * One valid candidate means unique, none means gap, several mean overlap.
 */
final readonly class WallClockResolver
{
    /** Larger than the widest distance between two UTC offsets (−12 h to +14 h); covers every affected transition. */
    private const int SEARCH_RADIUS_SECONDS = 2 * 86_400;

    /**
     * @throws NonexistentLocalTime on a gap and GapPolicy::Reject
     * @throws AmbiguousLocalTime   on an overlap and OverlapPolicy::Reject
     */
    public function resolve(
        LocalDateTime $wallClock,
        IanaTimeZone $zone,
        GapPolicy $gapPolicy,
        OverlapPolicy $overlapPolicy,
    ): ResolvedWallClock {
        $wallClockSeconds = $wallClock->wallClockSeconds();
        $periods = $zone->offsetPeriodsBetween(
            $wallClockSeconds - self::SEARCH_RADIUS_SECONDS,
            $wallClockSeconds + self::SEARCH_RADIUS_SECONDS,
        );
        $candidates = self::candidateInstants($wallClockSeconds, $periods);

        return match (count($candidates)) {
            0 => self::resolveGap($wallClock, $zone, $periods, $gapPolicy),
            1 => new ResolvedWallClock($zone->momentAt($candidates[0]), WallClockResolution::Unique),
            default => self::resolveOverlap($wallClock, $zone, $candidates, $overlapPolicy),
        };
    }

    /**
     * @param non-empty-list<array{start: int, offset: int}> $periods
     *
     * @return list<int> valid instants, chronological (the periods are)
     */
    private static function candidateInstants(int $wallClockSeconds, array $periods): array
    {
        $candidates = [];
        foreach ($periods as $index => $period) {
            $instant = $wallClockSeconds - $period['offset'];
            $periodEnd = $periods[$index + 1]['start'] ?? PHP_INT_MAX;
            if ($instant >= $period['start'] && $instant < $periodEnd) {
                $candidates[] = $instant;
            }
        }

        return $candidates;
    }

    /**
     * @param non-empty-list<array{start: int, offset: int}> $periods
     *
     * @throws NonexistentLocalTime
     */
    private static function resolveGap(
        LocalDateTime $wallClock,
        IanaTimeZone $zone,
        array $periods,
        GapPolicy $policy,
    ): ResolvedWallClock {
        $wallClockSeconds = $wallClock->wallClockSeconds();
        foreach ($periods as $index => $period) {
            if ($index === 0) {
                continue;
            }
            $offsetBefore = $periods[$index - 1]['offset'];
            $gapStart = $period['start'] + $offsetBefore;
            $gapEnd = $period['start'] + $period['offset'];
            if ($wallClockSeconds < $gapStart || $wallClockSeconds >= $gapEnd) {
                continue;
            }

            return match ($policy) {
                GapPolicy::Reject => throw new NonexistentLocalTime(
                    $wallClock,
                    $zone,
                    LocalDateTime::fromWallClockSeconds($gapStart),
                    LocalDateTime::fromWallClockSeconds($gapEnd),
                ),
            // Computed with the offset before the jump, the wall clock lands later by the gap's length.
                GapPolicy::ShiftForward => new ResolvedWallClock(
                    $zone->momentAt($wallClockSeconds - $offsetBefore),
                    WallClockResolution::ShiftedForwardOverGap,
                ),
            };
        }

        throw new \LogicException(sprintf(
            'Kein Kandidat für %s in %s, aber auch keine Lücke gefunden.',
            $wallClock,
            $zone,
        ));
    }

    /**
     * @param list<int> $candidates at least two, chronological
     *
     * @throws AmbiguousLocalTime
     */
    private static function resolveOverlap(
        LocalDateTime $wallClock,
        IanaTimeZone $zone,
        array $candidates,
        OverlapPolicy $policy,
    ): ResolvedWallClock {
        $earlier = $zone->momentAt($candidates[0]);
        $later = $zone->momentAt($candidates[count($candidates) - 1]);

        return match ($policy) {
            OverlapPolicy::Reject => throw new AmbiguousLocalTime($wallClock, $zone, $earlier, $later),
            OverlapPolicy::Earlier => new ResolvedWallClock($earlier, WallClockResolution::EarlierOfOverlap),
            OverlapPolicy::Later => new ResolvedWallClock($later, WallClockResolution::LaterOfOverlap),
        };
    }
}
