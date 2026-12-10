<?php

declare(strict_types=1);

namespace App\Timezone\Value;

use App\Timezone\Exception\EmptyInputException;
use App\Timezone\Exception\InvalidTimeZoneException;

/** One named IANA zone (kind: Zone, never an offset). */
final readonly class ZoneId
{
    /** @param non-empty-string $name */
    private function __construct(public string $name)
    {
    }

    public static function isKnown(string $name): bool
    {
        return in_array($name, \DateTimeZone::listIdentifiers(), true);
    }

    public static function fromString(string $name, string $field): self
    {
        if (trim($name) === '') {
            throw new EmptyInputException($field);
        }
        if (!self::isKnown($name)) {
            throw new InvalidTimeZoneException($name);
        }

        return new self($name);
    }

    public function toDateTimeZone(): \DateTimeZone
    {
        return new \DateTimeZone($this->name);
    }
}
