<?php

declare(strict_types=1);

namespace App\Timezone\Pipeline;

use App\Timezone\Domain\Model\ZoneName;
use App\Timezone\Pipeline\Stage\ConvertToTargetZoneStage;
use App\Timezone\Pipeline\Stage\FormatOutputStage;
use App\Timezone\Pipeline\Stage\ValidateInputStage;
use App\Timezone\Pipeline\Stage\VerifyResultStage;

/**
 * Die Schritt-Kette: validieren → umformen → prüfen → ausgeben. Jede Stufe
 * ist eine eigene Klasse mit eigener Berechnung und eigener
 * Eingabevalidierung; hier wird nur in dieser Reihenfolge aufgewendet.
 */
final class TimestampPipeline
{
    public function __construct(
        private readonly ValidateInputStage $validateInput,
        private readonly ConvertToTargetZoneStage $convertToTargetZone,
        private readonly VerifyResultStage $verifyResult,
        private readonly FormatOutputStage $formatOutput,
    ) {
    }

    public static function withDefaultStages(): self
    {
        return new self(
            new ValidateInputStage(),
            new ConvertToTargetZoneStage(),
            new VerifyResultStage(),
            new FormatOutputStage(),
        );
    }

    /**
     * Führt einen Zeitstempel durch die komplette Kette: entgegengenommen in
     * Zone A, umgeformt, geprüft und in Zone B ausgegeben.
     */
    public function run(string $rawTimestamp, ZoneName $sourceZone, ZoneName $targetZone): string
    {
        $timestamp = ($this->validateInput)($rawTimestamp, $sourceZone);
        $converted = ($this->convertToTargetZone)($timestamp, $targetZone);
        $verified = ($this->verifyResult)($timestamp, $converted, $targetZone);

        return ($this->formatOutput)($verified);
    }
}
