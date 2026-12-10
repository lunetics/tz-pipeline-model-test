<?php

declare(strict_types=1);

namespace TzPipeline\Time;

use DateTimeZone;
use InvalidArgumentException;

/**
 * Whitelist zulässiger Zonen: exakt die IANA-Namen aus
 * DateTimeZone::listIdentifiers(ALL_WITH_BC).
 *
 * Nicht zulässig sind feste Offsets ("+02:00") und Abkürzungen ("CEST", "EST"),
 * weil sie keine Sommerzeitregeln tragen bzw. mehrdeutig sind. Auch die
 * Groß-/Kleinschreibung muss stimmen: `new DateTimeZone('europe/berlin')`
 * würde PHP zwar akzeptieren, aber den falschen Namen weitertragen.
 */
final class TimeZoneCatalog
{
    /** @var array<string, true>|null Lazy geladen: Name → true */
    private ?array $identifiers = null;

    public function isKnown(string $identifier): bool
    {
        return isset($this->identifiers()[$identifier]);
    }

    /** @throws InvalidArgumentException wenn der Name nicht in der Whitelist steht */
    public function get(string $identifier): DateTimeZone
    {
        if (!$this->isKnown($identifier)) {
            throw new InvalidArgumentException(sprintf('Unbekannte Zeitzone "%s".', $identifier));
        }

        return new DateTimeZone($identifier);
    }

    /** Vorschlag bei Tippfehlern in Groß-/Kleinschreibung oder Leerzeichen, sonst null. */
    public function suggest(string $identifier): ?string
    {
        $needle = strtolower(trim($identifier));
        foreach (array_keys($this->identifiers()) as $known) {
            if (strtolower($known) === $needle) {
                return $known;
            }
        }

        return null;
    }

    /**
     * Ist das Objekt eine regelbasierte Zone aus der Whitelist?
     * (Offsets/Abkürzungen liefern bei getLocation() false.)
     */
    public function isRegionZone(DateTimeZone $zone): bool
    {
        return $zone->getLocation() !== false && $this->isKnown($zone->getName());
    }

    /** @return array<string, true> */
    private function identifiers(): array
    {
        return $this->identifiers ??= array_fill_keys(DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true);
    }
}
