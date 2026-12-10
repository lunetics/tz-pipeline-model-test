<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\Enum;

/** Wie eine Ortszeit der Quellzone zu genau einem instant wurde; hält die getroffene Wahl fest. */
enum WallClockResolution
{
    case Unique;
    case ShiftedForwardOverGap;
    case EarlierOfOverlap;
    case LaterOfOverlap;

    public function label(): string
    {
        return match ($this) {
            self::Unique => 'eindeutig',
            self::ShiftedForwardOverGap => 'lag in einer Umstellungslücke, um deren Länge vorwärts verschoben',
            self::EarlierOfOverlap => 'kam doppelt vor, frühere Instanz gewählt',
            self::LaterOfOverlap => 'kam doppelt vor, spätere Instanz gewählt',
        };
    }
}
