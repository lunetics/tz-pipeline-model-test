<?php

declare(strict_types=1);

namespace TzPipeline\Time;

use DateTimeZone;
use InvalidArgumentException;

/**
 * Whitelist of allowed zones: exactly the IANA names from
 * DateTimeZone::listIdentifiers(ALL_WITH_BC).
 *
 * Fixed offsets ("+02:00") and abbreviations ("CEST", "EST") are not allowed
 * because they carry no daylight-saving rules or are ambiguous. Casing must
 * also match: `new DateTimeZone('europe/berlin')` would indeed be accepted
 * by PHP, but would carry the wrong name on.
 */
final class TimeZoneCatalog
{
    /** @var array<string, true>|null Lazy loaded: name → true */
    private ?array $identifiers = null;

    public function isKnown(string $identifier): bool
    {
        return isset($this->identifiers()[$identifier]);
    }

    /** @throws InvalidArgumentException if the name is not in the whitelist */
    public function get(string $identifier): DateTimeZone
    {
        if (!$this->isKnown($identifier)) {
            throw new InvalidArgumentException(sprintf('Unbekannte Zeitzone "%s".', $identifier));
        }

        return new DateTimeZone($identifier);
    }

    /** Suggestion for casing typos or stray spaces, otherwise null. */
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
     * Is the object a rule-based zone from the whitelist?
     * (Offsets/abbreviations return false from getLocation().)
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
