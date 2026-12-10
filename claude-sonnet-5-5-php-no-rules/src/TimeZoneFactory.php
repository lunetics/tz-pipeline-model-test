<?php

declare(strict_types=1);

namespace TzPipeline;

use DateTimeZone;

/** Erzeugt nur echte IANA-Zonen; lehnt Offsets/Abkürzungen ("+02:00", "EST") ab. */
final class TimeZoneFactory
{
    public static function create(string $name, string $stage, string $label): DateTimeZone
    {
        if (trim($name) === '') {
            throw new EmptyInputException($stage, "$label darf nicht leer sein.");
        }
        if (!in_array($name, DateTimeZone::listIdentifiers(), true)) {
            throw new InvalidTimeZoneException($stage, "$label '$name' ist keine gültige IANA-Zeitzone.");
        }
        return new DateTimeZone($name);
    }
}
