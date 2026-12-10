<?php

declare(strict_types=1);

namespace TimePipeline\Exception;

/**
 * Die Ergebnis-Prüfung (Stufe 3) fand eine Inkonsistenz: falsche
 * Ziel-Zone oder fehlgeschlagener Round-Trip. Spezialfall:
 * InstantMismatchException — der Zeitpunkt selbst wurde nicht bewahrt.
 */
class ResultValidationException extends PipelineException
{
}
