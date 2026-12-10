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
 * The step chain: validate input → convert to target zone →
 * verify result → output.
 *
 * The chaining is deliberately explicit instead of going through a generic
 * stage list: every transition is statically typed this way (output type of
 * stage n = parameter type of stage n+1), and a miswired chain cannot even
 * come into existence.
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
     * Breaks off at the first failing stage.
     *
     * @throws PipelineException with stage() = the stage in which the error occurred
     */
    public function run(ConversionRequest $request): ConversionReport
    {
        $validated = $this->validateInput->apply($request);
        $converted = $this->convertZone->apply($validated);
        $verified = $this->verifyResult->apply($converted);

        return $this->formatOutput->apply($verified);
    }
}
