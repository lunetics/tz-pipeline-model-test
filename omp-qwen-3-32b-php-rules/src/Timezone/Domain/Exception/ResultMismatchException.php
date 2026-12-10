<?php

declare(strict_types=1);

namespace App\Timezone\Domain\Exception;

/**
 * The result of a stage deviates from its stage contract — e.g. the
 * conversion shifted the instant or it does not lie in the target zone.
 */
final class ResultMismatchException extends PipelineException
{
    public function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
