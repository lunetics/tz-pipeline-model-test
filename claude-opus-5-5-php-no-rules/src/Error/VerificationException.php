<?php

declare(strict_types=1);

namespace TzPipeline\Error;

use TzPipeline\Stage\StageId;

/** Fehler in Stufe 3 (Ergebnis prüfen): Umrechnungsergebnis verletzt eine Invariante. */
final class VerificationException extends PipelineException
{
    #[\Override]
    public function stage(): StageId
    {
        return StageId::VerifyResult;
    }
}
