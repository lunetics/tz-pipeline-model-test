<?php

declare(strict_types=1);

namespace TzPipeline;

/** Basis aller Pipeline-Fehler; trägt den Namen der fehlgeschlagenen Stufe. */
abstract class PipelineException extends \DomainException
{
    public function __construct(public readonly string $stage, string $message)
    {
        parent::__construct(sprintf('[%s] %s', $stage, $message));
    }
}

final class EmptyInputException extends PipelineException {}

final class InvalidTimeZoneException extends PipelineException {}

final class InvalidTimestampException extends PipelineException {}

/** Lokale Zeit existiert wegen Zeitumstellung nicht (Lücke im Frühjahr). */
final class NonexistentLocalTimeException extends PipelineException {}

/** Lokale Zeit tritt wegen Zeitumstellung zweimal auf (Herbst). */
final class AmbiguousLocalTimeException extends PipelineException {}

/** Interne Konsistenzprüfung nach der Umrechnung ist fehlgeschlagen. */
final class InconsistentResultException extends PipelineException {}
