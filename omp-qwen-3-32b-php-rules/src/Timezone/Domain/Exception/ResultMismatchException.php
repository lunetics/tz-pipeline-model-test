<?php

declare(strict_types=1);

namespace App\Timezone\Domain\Exception;

/**
 * Das Ergebnis einer Stufe weicht von ihrem Stufenvertrag ab — z. B. hat das
 * Umformen den instant verschoben oder liegt nicht in der Zielzone.
 */
final class ResultMismatchException extends PipelineException
{
    public function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
