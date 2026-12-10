<?php

declare(strict_types=1);

namespace App\Timezone\Validation;

use App\Timezone\Exception\InvalidStageInputException;
use App\Timezone\Value\VerifiedConversion;

/** Stufe 4, Eingabe: die Tagesverschiebung liegt im möglichen Bereich (Offsets −12h bis +14h → ±2 Tage). */
final class VerifiedConversionValidator
{
    private const int MAX_DAY_SHIFT = 2;

    public function validate(VerifiedConversion $input): void
    {
        if (abs($input->dayShift) > self::MAX_DAY_SHIFT) {
            throw new InvalidStageInputException('Render', sprintf('Tagesverschiebung %d unmöglich.', $input->dayShift));
        }
    }
}
