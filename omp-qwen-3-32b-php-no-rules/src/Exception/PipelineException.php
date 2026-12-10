<?php

declare(strict_types=1);

namespace TimePipeline\Exception;

use RuntimeException;

/**
 * Base class of all pipeline errors.
 *
 * Every stage throws a specialized subclass, so callers can tell exactly
 * which check failed — and at the same time catch all pipeline errors
 * with a single catch.
 */
class PipelineException extends RuntimeException
{
}
