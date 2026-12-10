<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\ValueObject;

use App\TimeConversion\Domain\Exception\InvalidTimeZone;

/**
 * A time zone with transition rules, named with its canonical IANA name ("Europe/Berlin").
 * Offsets and abbreviations are not zones (core/time §Arten) and are rejected.
 */
final readonly class IanaTimeZone implements \Stringable
{
    private function __construct(
        public string $name,
        private \DateTimeZone $zone,
    ) {}

    /**
     * Accepts only exactly spelled, canonical names of the tz database of this PHP installation.
     *
     * @throws InvalidTimeZone
     */
    public static function fromName(string $name): self
    {
        if (!in_array($name, \DateTimeZone::listIdentifiers(), strict: true)) {
            throw self::rejectionFor($name);
        }

        try {
            return new self($name, new \DateTimeZone($name));
        } catch (\DateInvalidTimeZoneException $e) {
            throw InvalidTimeZone::unknown($name, $e);
        }
    }

    /** UTC; the name is fixed, a failure would mean the tz database of the installation is broken. */
    public static function utc(): self
    {
        try {
            return new self('UTC', new \DateTimeZone('UTC'));
        } catch (\DateInvalidTimeZoneException $e) {
            throw new \LogicException('Die tz-Datenbank dieser PHP-Installation kennt UTC nicht.', previous: $e);
        }
    }

    public function toDateTimeZone(): \DateTimeZone
    {
        return $this->zone;
    }

    /** The same instant, displayed in this zone. */
    public function momentAt(int $unixSeconds): \DateTimeImmutable
    {
        return (new \DateTimeImmutable('@' . $unixSeconds))->setTimezone($this->zone);
    }

    /** The same instant as $moment, displayed in this zone. */
    public function convert(\DateTimeImmutable $moment): \DateTimeImmutable
    {
        return $moment->setTimezone($this->zone);
    }

    /** Does $moment carry exactly this zone (and not, say, a fixed offset with the same value)? */
    public function isZoneOf(\DateTimeImmutable $moment): bool
    {
        $zone = $moment->getTimezone();

        return $zone !== false && $zone->getName() === $this->name;
    }

    /**
     * Periods with equal offset between two instants, chronological. The first period starts
     * at $fromUnixSeconds with the offset valid there, every further one at a transition.
     *
     * @return non-empty-list<array{start: int, offset: int}>
     */
    public function offsetPeriodsBetween(int $fromUnixSeconds, int $toUnixSeconds): array
    {
        $transitions = $this->zone->getTransitions($fromUnixSeconds, $toUnixSeconds);
        // PHP returns false only for offset and abbreviation zones; fromName() lets only IANA zones in.
        if ($transitions === false || $transitions === []) {
            throw new \LogicException(sprintf('Zonenübergänge für %s sind nicht lesbar.', $this->name));
        }

        return array_map(static fn(array $transition): array => [
            'start' => $transition['ts'],
            'offset' => $transition['offset'],
        ], $transitions);
    }

    public function equals(self $other): bool
    {
        return $this->name === $other->name;
    }

    public function toString(): string
    {
        return $this->name;
    }

    #[\Override]
    public function __toString(): string
    {
        return $this->name;
    }

    private static function rejectionFor(string $name): InvalidTimeZone
    {
        $canonical = self::canonicalSpellingOf($name);
        if ($canonical !== null) {
            return InvalidTimeZone::nonCanonicalSpelling($name, $canonical);
        }

        try {
            $readable = new \DateTimeZone($name);
        } catch (\DateInvalidTimeZoneException $e) {
            return InvalidTimeZone::unknown($name, $e);
        }

        // PHP also reads offsets ("+02:00", "GMT+2") and abbreviations ("CEST") as a zone, both
        // without location and rules.
        $readableName = $readable->getName();

        return match (true) {
            $readable->getLocation() !== false => InvalidTimeZone::unknown($name),
            str_starts_with($readableName, '+'),
            str_starts_with($readableName, '-'),
                => InvalidTimeZone::offsetIsNotAZone($name),
            default => InvalidTimeZone::abbreviationIsNotAZone($name),
        };
    }

    private static function canonicalSpellingOf(string $name): ?string
    {
        $normalized = trim($name);
        foreach (\DateTimeZone::listIdentifiers() as $identifier) {
            if (strcasecmp($identifier, $normalized) === 0) {
                return $identifier;
            }
        }

        return null;
    }
}
