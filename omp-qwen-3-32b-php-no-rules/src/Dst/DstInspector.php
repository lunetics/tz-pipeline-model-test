<?php

declare(strict_types=1);

namespace TimePipeline\Dst;

use DateTimeImmutable;
use DateTimeZone;
use TimePipeline\Exception\UnparseableTimestampException;

/**
 * Untersucht, wie häufig eine Wanduhrzeit (ohne Zone) an einem Datum in
 * einer bestimmten Zeitzone tatsächlich vorkommt — der DST-Befund der
 * Pipeline.
 *
 * Methodik (nur PHP-Standardbibliothek):
 *  - Die Wanduhrzeit wird einmal als UTC geparst ("Wanduhr-Epoch") und
 *    einmal in der Ziel-Zone geankert; um den Anker wird ±72 h als
 *    Suchfenster für DateTimeZone::getTransitions() gesetzt.
 *  - getTransitions() liefert den Zustand am Fenster-Anfang plus alle
 *    Übergänge im Fenster. Paart man aufeinanderfolgende Einträge, so
 *    kennzeichnet jeder Offset-Wechsel einen Übergang beim späteren
 *    Eintrag (offsetBefore = Offset des früheren Eintrags).
 *  - Rückstellung (offsetBefore > offsetAfter): Wanduhrzeiten im
 *    Intervall [T + offsetAfter, T + offsetBefore) kommen zweimal vor
 *    (DST-Ende) → Ambiguous.
 *  - Vorstellung (offsetBefore < offsetAfter): Wanduhrzeiten im
 *    Intervall [T + offsetBefore, T + offsetAfter) existieren nicht
 *    (DST-Anfang) → Nonexistent.
 *  - Alles andere → Unique.
 *
 * Alle Intervallgrenzen sind "Wanduhr-Epochen": Übergangs-Epoch plus
 * Offset bzw. die Uhrzeit geparst in UTC — dadurch direkt vergleichbar.
 */
final class DstInspector
{
    /** Suchfenster um den Anker; reale DST-Übergänge liegen weiter auseinander. */
    private const WINDOW_SECONDS = 72 * 3600;

    public function __construct(private readonly string $format = 'Y-m-d H:i:s')
    {
    }

    /**
     * @throws UnparseableTimestampException wenn die Uhrzeit nicht zum Format passt.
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
                // Uhrzeit zurückgestellt: dieses Wanduhr-Intervall gibt es zweimal.
                if ($wallEpoch >= $transitionEpoch + $offsetAfter && $wallEpoch < $transitionEpoch + $offsetBefore) {
                    return WallClockOccurrence::Ambiguous;
                }
            } else {
                // Uhrzeit vorgestellt: dieses Wanduhr-Intervall existiert nicht.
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
