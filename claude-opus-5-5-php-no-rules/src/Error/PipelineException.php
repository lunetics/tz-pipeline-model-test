<?php

declare(strict_types=1);

namespace TzPipeline\Error;

use RuntimeException;
use Throwable;
use TzPipeline\Stage\StageId;

/**
 * Basis aller fachlichen Pipeline-Fehler.
 *
 * Wer nur „irgendein Pipeline-Fehler“ behandeln will, fängt diese Klasse;
 * wer gezielt reagieren will, fängt die stufenspezifische Unterklasse oder
 * wertet {@see self::$error} aus. Jeder Fehler weiß, in welcher Stufe er
 * entstanden ist ({@see self::stage()}).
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

    /** Einzeilige Darstellung für CLI-Ausgaben. */
    public function describe(): string
    {
        return sprintf('[%s] %s: %s', $this->stage()->label(), $this->error->value, $this->getMessage());
    }
}
