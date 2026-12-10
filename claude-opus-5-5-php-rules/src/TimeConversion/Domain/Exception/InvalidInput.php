<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\Exception;

use App\TimeConversion\Domain\Enum\ConversionStep;

/** Die Anfrage ist leer, falsch geschrieben oder beschreibt keine eindeutige Ortszeit. */
abstract class InvalidInput extends TimeConversionFailed
{
    #[\Override]
    final public function step(): ConversionStep
    {
        return ConversionStep::ValidateInput;
    }
}
