<?php

declare(strict_types=1);

namespace TimePipeline\Exception;

use RuntimeException;

/**
 * Basisklasse aller Pipeline-Fehler.
 *
 * Jede Stufe wirft eine spezialisierte Teilklasse, damit Aufrufer genau
 * unterscheiden können, welche Prüfung schlug — und gleichzeitig alle
 * Pipeline-Fehler mit einem einzigen catch einfangen können.
 */
class PipelineException extends RuntimeException
{
}
