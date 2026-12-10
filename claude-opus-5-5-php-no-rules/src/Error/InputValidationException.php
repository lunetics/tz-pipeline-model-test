<?php

declare(strict_types=1);

namespace TzPipeline\Error;

use TzPipeline\Stage\StageId;

/** Error in stage 1 (validate input): empty, unreadable or domain-invalid input. */
final class InputValidationException extends PipelineException
{
    #[\Override]
    public function stage(): StageId
    {
        return StageId::ValidateInput;
    }
}
