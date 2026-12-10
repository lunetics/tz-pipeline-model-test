<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\Enum;

/**
 * The four domain steps of a conversion, in execution order.
 * Every error of the conversion names the step in which it arose.
 */
enum ConversionStep
{
    case ValidateInput;
    case ConvertToTargetZone;
    case VerifyResult;
    case FormatOutput;

    public function number(): int
    {
        return match ($this) {
            self::ValidateInput => 1,
            self::ConvertToTargetZone => 2,
            self::VerifyResult => 3,
            self::FormatOutput => 4,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::ValidateInput => 'Eingabe validieren',
            self::ConvertToTargetZone => 'In die Zielzone umformen',
            self::VerifyResult => 'Ergebnis prüfen',
            self::FormatOutput => 'Ausgabe formatieren',
        };
    }
}
