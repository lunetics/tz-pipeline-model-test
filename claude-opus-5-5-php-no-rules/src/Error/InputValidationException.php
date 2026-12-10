<?php

declare(strict_types=1);

namespace TzPipeline\Error;

use TzPipeline\Stage\StageId;

/** Fehler in Stufe 1 (Eingabe validieren): leere, unlesbare oder fachlich ungültige Eingabe. */
final class InputValidationException extends PipelineException
{
    #[\Override]
    public function stage(): StageId
    {
        return StageId::ValidateInput;
    }
}
