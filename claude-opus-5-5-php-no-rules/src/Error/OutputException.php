<?php

declare(strict_types=1);

namespace TzPipeline\Error;

use TzPipeline\Stage\StageId;

/** Fehler in Stufe 4 (ausgeben): Ergebnis ist im Ausgabeformat nicht darstellbar. */
final class OutputException extends PipelineException
{
    #[\Override]
    public function stage(): StageId
    {
        return StageId::FormatOutput;
    }
}
