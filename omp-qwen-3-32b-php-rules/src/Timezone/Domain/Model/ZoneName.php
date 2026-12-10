<?php

declare(strict_types=1);

namespace App\Timezone\Domain\Model;

use App\Timezone\Domain\Exception\EmptyInputException;
use App\Timezone\Domain\Exception\UnknownTimeZoneException;

/**
 * Ein Zonenname an der Vertrauensgrenze: einmal geparst und geprüft
 * (core/design Gebot 4). Zulässig sind IANA-Namen ('Europe/Berlin') und
 * feste Offsets ('+02:00') — ein Offset bleibt aber ein Offset und keine
 * Zone mit Umstellungsregeln (core/time §Arten).
 */
final readonly class ZoneName
{
    private function __construct(private string $name)
    {
    }

    public static function fromString(string $name): self
    {
        $trimmed = trim($name);
        if ($trimmed === '') {
            throw new EmptyInputException('Zonenname');
        }

        try {
            new \DateTimeZone($trimmed);
        } catch (\DateException $e) {
            throw new UnknownTimeZoneException($trimmed, previous: $e);
        }

        return new self($trimmed);
    }

    public function toDateTimeZone(): \DateTimeZone
    {
        return new \DateTimeZone($this->name);
    }

    public function equals(self $other): bool
    {
        return $this->name === $other->name;
    }

    public function toString(): string
    {
        return $this->name;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
