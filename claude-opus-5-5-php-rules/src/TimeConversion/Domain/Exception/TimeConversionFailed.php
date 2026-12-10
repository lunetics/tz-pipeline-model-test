<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\Exception;

use App\TimeConversion\Domain\Enum\ConversionStep;

/**
 * Basis aller fachlich erwartbaren Fehler der Umrechnung. Der Rand (CLI, Demo) fängt genau diese
 * Klasse; Programmierfehler (TypeError, LogicException) laufen bewusst daran vorbei.
 */
abstract class TimeConversionFailed extends \DomainException
{
    abstract public function step(): ConversionStep;
}
