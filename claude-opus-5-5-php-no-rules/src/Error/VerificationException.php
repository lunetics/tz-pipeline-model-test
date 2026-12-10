<?php

declare(strict_types=1);

namespace TzPipeline\Error;

use TzPipeline\Stage\StageId;

/** Error in stage 3 (verify result): conversion result violates an invariant. */
final class VerificationException extends PipelineException
{
    #[\Override]
    public function stage(): StageId
    {
        return StageId::VerifyResult;
    }
}
