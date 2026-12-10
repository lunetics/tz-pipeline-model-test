<?php

declare(strict_types=1);

namespace App\Timezone\Pipeline\Stage;

use App\Timezone\Domain\Exception\EmptyInputException;
use App\Timezone\Domain\Exception\MalformedTimestampException;
use App\Timezone\Domain\Model\Timestamp;
use App\Timezone\Domain\Model\ZoneName;

/**
 * Stufe 1 — Eingabe validieren: leere Eingabe, Form und Kalendertag prüfen,
 * Offset-Deutung und DST-Politik festlegen (core/time Gebote 3 und 7).
 *
 * DST-Politik für wall-clock times ohne Offset — die Wahl steht hier im Code
 * und ist durch Tests festgehalten, nicht in der Voreinstellung der
 * Bibliothek:
 * - Doppelung (Herbstumstellung, dieselbe Uhrzeit kommt zweimal vor):
 *   die frühere Instanz gewinnt.
 * - Lücke (Frühjahrsumstellung, die Uhrzeit existiert nicht) und
 *   Datumsüberlauf (30.02.): nach vorn verschoben, wie es die Plattform tut.
 */
final class ValidateInputStage
{
    /** Form des Eingabevertrags: JJJJ-MM-TT[ T]HH:MM[:SS], optionaler Offset. */
    private const INPUT_PATTERN = '/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?(Z|[+-]\d{2}(?::?\d{2})?)?$/D';

    /**
     * Umstellungsgrößen moderner IANA-Zonen (30, 45, 60 und 90 Minuten).
     * Ältere, größere Umstellungen liegen außerhalb des gültigen Bereichs.
     */
    private const DST_SHIFT_SECONDS = [1800, 2700, 3600, 5400];

    public function __invoke(string $rawTimestamp, ZoneName $sourceZone): Timestamp
    {
        $input = $this->validate($rawTimestamp);
        $zone = $sourceZone->toDateTimeZone();

        try {
            $instant = new \DateTimeImmutable($rawTimestamp, $zone);
        } catch (\DateException $e) {
            // Eng über die gemeinsame Basis gefangen (php/idioms Gebot 25);
            // die Ursache bleibt an previous erhalten.
            throw new MalformedTimestampException($rawTimestamp, previous: $e);
        }

        if ($input['hasOffset']) {
            // Ein Offset sticht die Zone A: der Moment steht damit fest
            // (core/time Gebot 3); die Zone A ist nur der Rückfall.
            return Timestamp::fromDateTime($instant);
        }

        return Timestamp::fromDateTime($this->resolveWallClockTime($instant, $input['wallClock']));
    }

    /**
     * (b) Validierung der Stufeneingabe: leere Eingabe und Form.
     *
     * @return array{hasOffset: bool, wallClock: string}
     */
    private function validate(string $rawTimestamp): array
    {
        if (trim($rawTimestamp) === '') {
            throw new EmptyInputException('Zeitstempel');
        }

        if (!preg_match(self::INPUT_PATTERN, $rawTimestamp, $matches)) {
            throw new MalformedTimestampException(
                $rawTimestamp,
                'Erwartet wird JJJJ-MM-TT HH:MM[:SS], optional mit Offset.',
            );
        }

        $seconds = $matches[6] ?? '00';

        return [
            'hasOffset' => ($matches[7] ?? '') !== '',
            'wallClock' => $matches[1] . '-' . $matches[2] . '-' . $matches[3]
                . ' ' . $matches[4] . ':' . $matches[5] . ':' . $seconds,
        ];
    }

    /**
     * (a) Berechnung: eine wall-clock time ohne Offset in Zone A auflösen.
     */
    private function resolveWallClockTime(\DateTimeImmutable $instant, string $wallClock): \DateTimeImmutable
    {
        if ($instant->format('Y-m-d H:i:s') !== $wallClock) {
            // Lücke oder Überlauf: die Plattform hat nach vorn verschoben —
            // dieser Versatz ist die deklarierte Politik.
            return $instant;
        }

        foreach (self::DST_SHIFT_SECONDS as $shiftSeconds) {
            $earlier = $instant->sub(new \DateInterval(sprintf('PT%dS', $shiftSeconds)));

            // Die zweite Vorkommnis der Uhrzeit liegt genau eine Umstellung
            // entfernt; als Dauer (DateInterval) gerechnet, nicht als
            // Kalenderschritt (php/idioms Gebot 23). Trifft sie die
            // wall-clock time, ist die Eingabe gedoppelt — die frühere
            // Instanz gewinnt.
            if ($earlier->format('Y-m-d H:i:s') === $wallClock) {
                return $earlier;
            }
        }

        return $instant;
    }
}
