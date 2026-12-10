<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline;

use App\TimeConversion\Application\Pipeline\Stage\ConvertToTargetZoneStage;
use App\TimeConversion\Application\Pipeline\Stage\FormatOutputStage;
use App\TimeConversion\Application\Pipeline\Stage\ValidateInputStage;
use App\TimeConversion\Application\Pipeline\Stage\VerifyResultStage;
use App\TimeConversion\Domain\Exception\TimeConversionFailed;

/**
 * The step chain: validate input → convert into the target zone → verify the result → format output.
 * Every stage checks its own input first; the first violation breaks the chain with a
 * TimeConversionFailed subclass that names its step. The handoffs are statically typed,
 * therefore the chain is written out instead of wired through a generic stage list.
 */
final readonly class TimeZoneConversionPipeline
{
    public function __construct(
        private ValidateInputStage $validateInput = new ValidateInputStage(),
        private ConvertToTargetZoneStage $convertToTargetZone = new ConvertToTargetZoneStage(),
        private VerifyResultStage $verifyResult = new VerifyResultStage(),
        private FormatOutputStage $formatOutput = new FormatOutputStage(),
    ) {}

    /** @throws TimeConversionFailed */
    public function run(ConversionRequest $request): FormattedConversion
    {
        $validated = $this->validateInput->process($request);
        $converted = $this->convertToTargetZone->process($validated);
        $verified = $this->verifyResult->process($converted);

        return $this->formatOutput->process($verified);
    }
}
