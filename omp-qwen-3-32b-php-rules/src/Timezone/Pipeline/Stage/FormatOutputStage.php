<?php

declare(strict_types=1);

namespace App\Timezone\Pipeline\Stage;

use App\Timezone\Domain\Exception\ResultMismatchException;
use App\Timezone\Domain\Model\Timestamp;

/**
 * Stufe 4 — Ausgeben: menschenlesbarer String in Zone B. Eine Ausgabe für
 * Menschen trägt den Offset der benannten Zone und nennt die Zone
 * (core/time Gebot 3).
 */
final class FormatOutputStage
{
    private const OUTPUT_FORMAT = 'Y-m-d H:i:sP';

    public function __invoke(Timestamp $timestamp): string
    {
        $zoneName = $timestamp->zoneName();

        // (b) Validierung der Stufeneingabe: das Ergebnis muss benennbar
        // sein, sonst wäre die Ausgabe ohne Zone — der Vertrag der Stufe
        // „ausgeben in Zone B" wäre verletzt.
        if ($zoneName === '') {
            throw new ResultMismatchException('Das Ergebnis trägt keinen Zonennamen und kann nicht benannt ausgegeben werden.');
        }

        return $timestamp->format(self::OUTPUT_FORMAT) . ' ' . $zoneName;
    }
}
