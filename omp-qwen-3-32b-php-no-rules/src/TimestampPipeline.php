<?php

declare(strict_types=1);

namespace TimePipeline;

use DateTimeZone;
use TimePipeline\Stage\FormattingStage;
use TimePipeline\Stage\ParseTimestampStage;
use TimePipeline\Stage\ResultValidationStage;
use TimePipeline\Stage\ZoneConversionStage;
use TimePipeline\ValueObject\ConversionReport;
use TimePipeline\ValueObject\TimestampInput;

/**
 * Bequemer Einstieg in die Schritt-Kette: verkettet die vier Stufen
 * (Eingabe validieren → umformen → Ergebnis prüfen → ausgeben) und
 * führt sie auf einer Eingabe aus.
 *
 * Die Kette bleibt echte Verkettung — jeder convert()-Aufruf baut die
 * vier Stufen explizit auf (mit den Aufruf-Kontexten Ziel-Zone und
 * Format) und wendet sie über StagePipeline nacheinander an; nichts
 * ist in einem Gott-Objekt versteckt.
 */
final class TimestampPipeline
{
    public const DEFAULT_INPUT_FORMAT = 'Y-m-d H:i:s';
    public const DEFAULT_OUTPUT_FORMAT = 'Y-m-d H:i:s T';

    public function __construct(
        private readonly string $inputFormat = self::DEFAULT_INPUT_FORMAT,
        private readonly string $outputFormat = self::DEFAULT_OUTPUT_FORMAT,
    ) {
    }

    /**
     * Führt eine Roheingabe durch die gesamte Kette.
     *
     * @throws Exception\PipelineException wenn eine Stufe ihre Eingabe
     *         nicht validieren kann.
     */
    public function convert(TimestampInput $input, DateTimeZone|string $targetZone): ConversionReport
    {
        $pipeline = (new StagePipeline())
            ->pipe(new ParseTimestampStage($this->inputFormat))
            ->pipe(new ZoneConversionStage($targetZone))
            ->pipe(new ResultValidationStage())
            ->pipe(new FormattingStage($this->outputFormat));

        /** @var ConversionReport $report */
        $report = $pipeline->run($input);

        return $report;
    }

    /**
     * Convenience für den häufigsten Fall: Rohe Strings statt
     * Value-Objects übergeben.
     *
     * @throws Exception\PipelineException
     */
    public function convertString(string $rawTimestamp, string $sourceZoneName, DateTimeZone|string $targetZone): ConversionReport
    {
        return $this->convert(new TimestampInput($rawTimestamp, $sourceZoneName), $targetZone);
    }
}
