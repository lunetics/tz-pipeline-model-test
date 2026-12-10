<?php

declare(strict_types=1);

namespace TzPipeline\Error;

use TzPipeline\Stage\StageId;

/** Error in stage 4 (output): result is not representable in the output format. */
final class OutputException extends PipelineException
{
    #[\Override]
    public function stage(): StageId
    {
        return StageId::FormatOutput;
    }
}
