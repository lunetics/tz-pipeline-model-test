<?php

declare(strict_types=1);

namespace TzPipeline\Error;

use RuntimeException;
use Throwable;
use TzPipeline\Stage\StageId;

/**
 * Base of all domain pipeline errors.
 *
 * Whoever only wants to handle "some pipeline error" catches this class;
 * whoever wants to react selectively catches the stage-specific subclass or
 * evaluates {@see self::$error}. Every error knows in which stage it
 * arose ({@see self::stage()}).
 */
abstract class PipelineException extends RuntimeException
{
    final public function __construct(
        public readonly ErrorCode $error,
        string $message,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    abstract public function stage(): StageId;

    /** One-line representation for CLI output. */
    public function describe(): string
    {
        return sprintf('[%s] %s: %s', $this->stage()->label(), $this->error->value, $this->getMessage());
    }
}
