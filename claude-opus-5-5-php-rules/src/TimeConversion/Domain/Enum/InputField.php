<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\Enum;

/** The three required fields of a conversion request. */
enum InputField
{
    case Timestamp;
    case SourceZone;
    case TargetZone;

    public function label(): string
    {
        return match ($this) {
            self::Timestamp => 'Zeitstempel',
            self::SourceZone => 'Quellzone',
            self::TargetZone => 'Zielzone',
        };
    }
}
