<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\ValueObject;

use App\TimeConversion\Domain\Exception\InvalidTimeZone;

/**
 * Eine Zeitzone mit Umstellungsregeln, benannt mit ihrem kanonischen IANA-Namen ("Europe/Berlin").
 * Offsets und Abkürzungen sind keine Zonen (core/time §Arten) und werden abgewiesen.
 */
final readonly class IanaTimeZone implements \Stringable
{
    private function __construct(
        public string $name,
        private \DateTimeZone $zone,
    ) {}

    /**
     * Nimmt nur exakt geschriebene, kanonische Namen der tz-Datenbank dieser PHP-Installation an.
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

    /** UTC; der Name steht fest, ein Fehlschlag hieße, die tz-Datenbank der Installation ist kaputt. */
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

    /** Derselbe instant, dargestellt in dieser Zone. */
    public function momentAt(int $unixSeconds): \DateTimeImmutable
    {
        return (new \DateTimeImmutable('@' . $unixSeconds))->setTimezone($this->zone);
    }

    /** Derselbe instant wie $moment, dargestellt in dieser Zone. */
    public function convert(\DateTimeImmutable $moment): \DateTimeImmutable
    {
        return $moment->setTimezone($this->zone);
    }

    /** Trägt $moment genau diese Zone (und nicht etwa einen festen Offset mit gleichem Wert)? */
    public function isZoneOf(\DateTimeImmutable $moment): bool
    {
        $zone = $moment->getTimezone();

        return $zone !== false && $zone->getName() === $this->name;
    }

    /**
     * Abschnitte mit gleichem Offset zwischen zwei instants, chronologisch. Der erste Abschnitt beginnt
     * bei $fromUnixSeconds mit dem dort gültigen Offset, jeder weitere an einem Übergang.
     *
     * @return non-empty-list<array{start: int, offset: int}>
     */
    public function offsetPeriodsBetween(int $fromUnixSeconds, int $toUnixSeconds): array
    {
        $transitions = $this->zone->getTransitions($fromUnixSeconds, $toUnixSeconds);
        // PHP liefert false nur für Offset- und Abkürzungszonen; fromName() lässt nur IANA-Zonen herein.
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

        // PHP liest auch Offsets ("+02:00", "GMT+2") und Abkürzungen ("CEST") als Zone, beide ohne Ort und Regeln.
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
