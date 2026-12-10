<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\Exception;

use App\TimeConversion\Domain\Enum\ConversionStep;

/**
 * Base of all domain-expected errors of the conversion. The edge (CLI, demo) catches exactly this
 * class; programming errors (TypeError, LogicException) deliberately run past it.
 */
abstract class TimeConversionFailed extends \DomainException
{
    abstract public function step(): ConversionStep;
}
