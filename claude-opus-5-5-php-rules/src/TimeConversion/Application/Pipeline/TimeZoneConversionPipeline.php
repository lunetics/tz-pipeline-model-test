<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline;

use App\TimeConversion\Application\Pipeline\Stage\ConvertToTargetZoneStage;
use App\TimeConversion\Application\Pipeline\Stage\FormatOutputStage;
use App\TimeConversion\Application\Pipeline\Stage\ValidateInputStage;
use App\TimeConversion\Application\Pipeline\Stage\VerifyResultStage;
use App\TimeConversion\Domain\Exception\TimeConversionFailed;

/**
 * Die Schritt-Kette: Eingabe validieren → in die Zielzone umformen → Ergebnis prüfen → Ausgabe formatieren.
 * Jede Stufe prüft zuerst ihre eigene Eingabe; der erste Verstoß bricht die Kette mit einer
 * TimeConversionFailed-Unterklasse ab, die ihren Schritt nennt. Die Übergaben sind statisch typisiert,
 * deshalb ist die Kette ausgeschrieben statt über eine generische Stufen-Liste verdrahtet.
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
