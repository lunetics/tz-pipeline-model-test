<?php

declare(strict_types=1);

namespace TzPipeline\Error;

use TzPipeline\Stage\StageId;

/** Error in stage 2 (convert to target zone): precondition of the conversion violated. */
final class ConversionException extends PipelineException
{
    #[\Override]
    public function stage(): StageId
    {
        return StageId::ConvertZone;
    }
}
