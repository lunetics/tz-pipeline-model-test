<?php

declare(strict_types=1);

namespace TzPipeline\Error;

use TzPipeline\Stage\StageId;

/** Fehler in Stufe 2 (in Zielzone umformen): Vorbedingung der Umrechnung verletzt. */
final class ConversionException extends PipelineException
{
    #[\Override]
    public function stage(): StageId
    {
        return StageId::ConvertZone;
    }
}
