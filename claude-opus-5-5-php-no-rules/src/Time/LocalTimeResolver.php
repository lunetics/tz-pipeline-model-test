<?php

declare(strict_types=1);

namespace TzPipeline\Time;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/**
 * Bildet eine Wanduhrzeit in einer Zone auf ALLE passenden Zeitpunkte ab.
 *
 *  - 0 Treffer: die Ortszeit existiert nicht (Lücke, z. B. Sommerzeitbeginn
 *    02:00→03:00 oder der übersprungene 30.12.2011 in Pacific/Apia)
 *  - 1 Treffer: eindeutig
 *  - 2 Treffer: mehrdeutig (Rückstellung der Uhr)
 *
 * Verfahren: Alle Offsets, die die Zone im Umfeld der Ortszeit annimmt, werden
 * gesammelt; für jeden Offset wird der Kandidat „Wanduhr − Offset“ gebildet und
 * nur behalten, wenn er in der Zone tatsächlich wieder genau diese Wanduhr zeigt.
 * Damit hängt die Logik nicht an PHPs stillschweigender Korrektur
 * (Lücke → vorwärts schieben, Mehrdeutigkeit → eine Variante wählen) und
 * funktioniert auch für 30-Minuten-Umstellungen (Australia/Lord_Howe).
 */
final class LocalTimeResolver
{
    /** Größer als jede mögliche Offset-Differenz (−12 h … +14 h = 26 h). */
    private const int SEARCH_WINDOW_SECONDS = 2 * 86_400;

    /** @return list<DateTimeImmutable> aufsteigend nach Zeitpunkt, jeweils in $zone */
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

    /** @return list<int> alle UTC-Offsets (Sekunden), die $zone im Suchfenster annimmt */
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
