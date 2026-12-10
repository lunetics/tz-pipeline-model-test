<?php

declare(strict_types=1);

namespace TzPipeline\Time;

use DateTimeImmutable;

/**
 * Unterstützter Jahresbereich 0001–9999 (vierstellige Jahre gemäß ISO 8601).
 *
 * PHP selbst rechnet auch mit Jahr 10000+ weiter – das Ergebnis wäre aber im
 * Ausgabeformat nicht mehr eindeutig darstellbar. Deshalb prüfen Eingabe,
 * Umrechnung, Ergebnisprüfung und Ausgabe gegen genau diese Grenze.
 */
final class SupportedYears
{
    public const int MIN = 1;
    public const int MAX = 9999;

    public static function containsYear(int $year): bool
    {
        return $year >= self::MIN && $year <= self::MAX;
    }

    public static function contains(DateTimeImmutable $time): bool
    {
        return self::containsYear((int) $time->format('Y'));
    }

    public static function describe(): string
    {
        return sprintf('%04d–%04d', self::MIN, self::MAX);
    }
}
