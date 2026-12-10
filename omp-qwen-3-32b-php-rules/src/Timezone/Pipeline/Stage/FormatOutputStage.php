<?php

declare(strict_types=1);

namespace App\Timezone\Pipeline\Stage;

use App\Timezone\Domain\Exception\ResultMismatchException;
use App\Timezone\Domain\Model\Timestamp;

/**
 * Stage 4 — format output: human-readable string in zone B. An output for
 * humans carries the offset of the named zone and names the zone
 * (core/time rule 3).
 */
final class FormatOutputStage
{
    private const OUTPUT_FORMAT = 'Y-m-d H:i:sP';

    public function __invoke(Timestamp $timestamp): string
    {
        $zoneName = $timestamp->zoneName();

        // (b) Validation of the stage input: the result must be nameable,
        // otherwise the output would be without zone — the contract of the
        // stage "output in zone B" would be violated.
        if ($zoneName === '') {
            throw new ResultMismatchException('Das Ergebnis trägt keinen Zonennamen und kann nicht benannt ausgegeben werden.');
        }

        return $timestamp->format(self::OUTPUT_FORMAT) . ' ' . $zoneName;
    }
}
