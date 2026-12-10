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
 * Bildet eine wall-clock time in einer IANA-Zone auf genau einen instant ab. DST gap und DST overlap
 * entscheidet die übergebene Politik ausdrücklich (core/time Gebot 7), nie die Voreinstellung des
 * PHP-Parsers: Der Konstruktor, setTime() und modify() wählen dort verschieden.
 *
 * Verfahren: Für jeden Offset-Abschnitt der Zone um die Ortszeit herum wird der instant
 * "Ortszeit minus Offset" gebildet; gültig ist er nur, wenn er in seinem eigenen Abschnitt liegt.
 * Ein gültiger Kandidat heißt eindeutig, keiner heißt Lücke, mehrere heißen Überlappung.
 */
final readonly class WallClockResolver
{
    /** Größer als der weiteste Abstand zweier UTC-Offsets (−12 h bis +14 h); erfasst jeden betroffenen Übergang. */
    private const int SEARCH_RADIUS_SECONDS = 2 * 86_400;

    /**
     * @throws NonexistentLocalTime bei einer Lücke und GapPolicy::Reject
     * @throws AmbiguousLocalTime   bei einer Überlappung und OverlapPolicy::Reject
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
     * @return list<int> gültige instants, chronologisch (die Abschnitte sind es)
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
                // Mit dem Offset vor dem Sprung gerechnet, landet die Ortszeit um die Lückenlänge später.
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
     * @param list<int> $candidates mindestens zwei, chronologisch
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
