<?php

declare(strict_types=1);

namespace App\Timezone\Validation;

use App\Timezone\Exception\InvalidStageInputException;
use App\Timezone\Value\VerifiedConversion;

/** Stage 4, input: the day shift lies in the possible range (offsets −12h to +14h → ±2 days). */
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
