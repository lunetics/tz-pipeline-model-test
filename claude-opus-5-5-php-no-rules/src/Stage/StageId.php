<?php

declare(strict_types=1);

namespace TzPipeline\Stage;

/** Identität und Reihenfolge der vier Pipeline-Stufen. */
enum StageId: string
{
    case ValidateInput = 'validate-input';
    case ConvertZone = 'convert-zone';
    case VerifyResult = 'verify-result';
    case FormatOutput = 'format-output';

    public function position(): int
    {
        return match ($this) {
            self::ValidateInput => 1,
            self::ConvertZone => 2,
            self::VerifyResult => 3,
            self::FormatOutput => 4,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::ValidateInput => 'Eingabe validieren',
            self::ConvertZone => 'in Zielzone umformen',
            self::VerifyResult => 'Ergebnis prüfen',
            self::FormatOutput => 'ausgeben',
        };
    }
}
