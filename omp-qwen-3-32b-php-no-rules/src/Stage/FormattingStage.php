<?php

declare(strict_types=1);

namespace TimePipeline\Stage;

use TimePipeline\Exception\InvalidFormatException;
use TimePipeline\Exception\InvalidStageInputException;
use TimePipeline\Stage;
use TimePipeline\ValueObject\ConversionReport;
use TimePipeline\ValueObject\ValidatedConversion;

/**
 * Stufe 4 — ausgeben.
 *
 * Eingabe:  ValidatedConversion (aus Stufe 3)
 * Ausgabe:  ConversionReport (formatierter Output + alles Sichtbare)
 *
 * Validierung:
 *  - Eingabe ist eine ValidatedConversion
 *  - Das Ausgabe-Format ist nicht leer (schon im Konstruktor + hier)
 *
 * Berechnung:
 *  - Formatierung des Umformungs-Ergebnisses und Zusammenstellung des
 *    Reports (Eingang, Zonen, Uhrzeiten, Offsets, Zeitpunkt, DST-Befund).
 *
 * @implements Stage<ValidatedConversion, ConversionReport>
 */
final class FormattingStage implements Stage
{
    public function __construct(private readonly string $outputFormat = 'Y-m-d H:i:s T')
    {
        if (trim($outputFormat) === '') {
            throw InvalidFormatException::empty();
        }
    }

    public function name(): string
    {
        return 'Ausgabe-Formatierung';
    }

    public function validate(mixed $input): void
    {
        if (!$input instanceof ValidatedConversion) {
            throw InvalidStageInputException::forStage($this->name(), ValidatedConversion::class, $input);
        }

        if (trim($this->outputFormat) === '') {
            throw InvalidFormatException::empty();
        }
    }

    public function apply(mixed $input): mixed
    {
        if (!$input instanceof ValidatedConversion) {
            throw InvalidStageInputException::forStage($this->name(), ValidatedConversion::class, $input);
        }

        $source = $input->source;
        $converted = $input->converted;

        return new ConversionReport(
            $source->originWallClock ?? $source->wallClock(),
            $input->sourceZoneName,
            $input->targetZoneName,
            $input->instant,
            $source->wallClock(),
            $converted->wallClock(),
            $source->format('P (T)'),
            $converted->format('P (T)'),
            $input->occurrence,
            $converted->format($this->outputFormat),
        );
    }
}
