<?php

declare(strict_types=1);

namespace TimePipeline\Exception;

/**
 * The result check (stage 3) found an inconsistency: wrong target
 * zone or failed round-trip. Special case:
 * InstantMismatchException — the instant itself was not preserved.
 */
class ResultValidationException extends PipelineException
{
}
