<?php

declare(strict_types=1);

namespace TzPipeline;

use TzPipeline\Error\PipelineException;
use TzPipeline\Model\ConversionReport;
use TzPipeline\Model\ConversionRequest;
use TzPipeline\Stage\InputValidationStage;
use TzPipeline\Stage\OutputFormattingStage;
use TzPipeline\Stage\ResultVerificationStage;
use TzPipeline\Stage\ZoneConversionStage;

/**
 * Die Schritt-Kette: Eingabe validieren → in Zielzone umformen →
 * Ergebnis prüfen → ausgeben.
 *
 * Die Verkettung ist bewusst explizit statt über eine generische
 * Stage-Liste: Jeder Übergang ist so statisch typisiert (Ausgabetyp von
 * Stufe n = Parametertyp von Stufe n+1), und eine falsch verdrahtete Kette
 * kann gar nicht erst entstehen.
 */
final class TimezonePipeline
{
    public function __construct(
        private readonly InputValidationStage $validateInput = new InputValidationStage(),
        private readonly ZoneConversionStage $convertZone = new ZoneConversionStage(),
        private readonly ResultVerificationStage $verifyResult = new ResultVerificationStage(),
        private readonly OutputFormattingStage $formatOutput = new OutputFormattingStage(),
    ) {
    }

    /**
     * Bricht bei der ersten fehlschlagenden Stufe ab.
     *
     * @throws PipelineException mit stage() = Stufe, in der der Fehler auftrat
     */
    public function run(ConversionRequest $request): ConversionReport
    {
        $validated = $this->validateInput->apply($request);
        $converted = $this->convertZone->apply($validated);
        $verified = $this->verifyResult->apply($converted);

        return $this->formatOutput->apply($verified);
    }
}
