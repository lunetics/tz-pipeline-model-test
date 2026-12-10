<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\Exception;

use App\TimeConversion\Domain\Enum\ConversionStep;

/** The request is empty, misspelled, or describes no unique wall clock. */
abstract class InvalidInput extends TimeConversionFailed
{
    #[\Override]
    final public function step(): ConversionStep
    {
        return ConversionStep::ValidateInput;
    }
}
