<?php

declare(strict_types=1);

namespace TzPipeline;

/** Base of all pipeline errors; carries the name of the failed stage. */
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

/** Local time does not exist because of the clock switch (gap in spring). */
final class NonexistentLocalTimeException extends PipelineException {}

/** Local time occurs twice because of the clock switch (autumn). */
final class AmbiguousLocalTimeException extends PipelineException {}

/** Internal consistency check after the conversion failed. */
final class InconsistentResultException extends PipelineException {}
