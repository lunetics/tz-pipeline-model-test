<?php

declare(strict_types=1);

namespace TimePipeline\Stage;

use TimePipeline\Exception\InstantMismatchException;
use TimePipeline\Exception\InvalidStageInputException;
use TimePipeline\Exception\ResultValidationException;
use TimePipeline\Stage;
use TimePipeline\ValueObject\ConversionResult;
use TimePipeline\ValueObject\ValidatedConversion;

/**
 * Stufe 3 — Ergebnis prüfen.
 *
 * Eingabe:  ConversionResult (aus Stufe 2)
 * Ausgabe:  ValidatedConversion (geprüfte Umformung + DST-Befund)
 *
 * Validierung der Eingabe — drei unabhängige Prüfungen:
 *  1. Zeitpunkt bewahrt: UTC-Epoch von Quelle und Ergebnis identisch
 *     (InstantMismatchException, falls nicht).
 *  2. Ziel-Zone korrekt: das Ergebnis liegt in der angeforderten Zone.
 *  3. Round-Trip: zurück in die Quell-Zone ergibt denselben Zeitpunkt.
 *
 * Berechnung:
 *  - Kapselt die geprüfte Umformung in ValidatedConversion; der DST-Befund
 *    der Eingabeseite wandert mit.
 *
 * @implements Stage<ConversionResult, ValidatedConversion>
 */
final class ResultValidationStage implements Stage
{
    public function name(): string
    {
        return 'Ergebnis-Prüfung';
    }

    public function validate(mixed $input): void
    {
        if (!$input instanceof ConversionResult) {
            throw InvalidStageInputException::forStage($this->name(), ConversionResult::class, $input);
        }

        if ($input->source->epoch() !== $input->converted->epoch()) {
            throw new InstantMismatchException($input->source->epoch(), $input->converted->epoch());
        }

        if ($input->converted->zoneName() !== $input->targetZoneName) {
            throw new ResultValidationException(sprintf(
                'Ergebnis liegt in Zone "%s", erwartet wurde die Ziel-Zone "%s".',
                $input->converted->zoneName(),
                $input->targetZoneName,
            ));
        }

        $roundTrip = $input->converted->toZone($input->source->zoneName());
        if ($roundTrip->epoch() !== $input->source->epoch()) {
            throw new ResultValidationException(sprintf(
                'Round-Trip %s → %s → %s bewahrt den Zeitpunkt nicht (Epochen %d vs. %d).',
                $input->source->zoneName(),
                $input->targetZoneName,
                $input->source->zoneName(),
                $roundTrip->epoch(),
                $input->source->epoch(),
            ));
        }
    }

    public function apply(mixed $input): mixed
    {
        if (!$input instanceof ConversionResult) {
            throw InvalidStageInputException::forStage($this->name(), ConversionResult::class, $input);
        }

        return new ValidatedConversion(
            $input->source,
            $input->converted,
            $input->source->epoch(),
            $input->source->zoneName(),
            $input->targetZoneName,
            $input->source->occurrence,
        );
    }
}
