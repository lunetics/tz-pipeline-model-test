<?php

declare(strict_types=1);

namespace App\Timezone\Parsing;

use App\Timezone\Exception\AmbiguousLocalTimeException;
use App\Timezone\Exception\NonExistentLocalTimeException;
use App\Timezone\Value\ZoneId;

/**
 * Entscheidet DST gap und DST overlap ausdrücklich (core/time Gebot 7): beides wird abgewiesen.
 * Die Parser-Voreinstellung von PHP wird nicht benutzt — gesucht werden alle instants, die
 * in der Zone genau diese wall-clock time zeigen.
 */
final class WallClockResolver
{
    private const int NEIGHBOUR_SECONDS = 86_400;

    /**
     * @param int    $wallClockSeconds wall-clock time, als UTC-Sekunden gelesen
     * @param string $display          Originaleingabe für die Fehlermeldung
     */
    public function resolve(int $wallClockSeconds, ZoneId $zone, string $display): \DateTimeImmutable
    {
        $timeZone = $zone->toDateTimeZone();
        $candidateOffsets = array_unique([
            $timeZone->getOffset($this->instantAt($wallClockSeconds - self::NEIGHBOUR_SECONDS)),
            $timeZone->getOffset($this->instantAt($wallClockSeconds + self::NEIGHBOUR_SECONDS)),
        ]);

        $instants = [];
        foreach ($candidateOffsets as $offset) {
            $instant = $wallClockSeconds - $offset;
            if ($timeZone->getOffset($this->instantAt($instant)) === $offset) {
                $instants[$instant] = true;
            }
        }

        return match (count($instants)) {
            0 => throw new NonExistentLocalTimeException($display, $zone->name),
            1 => $this->instantAt((int) array_key_first($instants))->setTimezone($timeZone),
            default => throw new AmbiguousLocalTimeException($display, $zone->name),
        };
    }

    private function instantAt(int $timestamp): \DateTimeImmutable
    {
        return new \DateTimeImmutable(sprintf('@%d', $timestamp));
    }
}
