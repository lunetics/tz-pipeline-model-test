<?php

declare(strict_types=1);

namespace TimePipeline\Stage;

use DateTimeZone;
use TimePipeline\Exception\InvalidStageInputException;
use TimePipeline\Stage;
use TimePipeline\ValueObject\ConversionResult;
use TimePipeline\ValueObject\Timestamp;

/**
 * Stufe 2 — in die Ziel-Zone umformen.
 *
 * Eingabe:  Timestamp (aus Stufe 1)
 * Ausgabe:  ConversionResult (Quelle + umgeformter Zeitstempel + Ziel-Zonen-Name)
 *
 * Validierung der Eingabe:
 *  - Eingabe ist ein Timestamp
 *  - Die Ziel-Zone ist gültig (schon im Konstruktor: InvalidTimezoneException)
 *  - Die Quell-Zone des Zeitstempels ist noch auflösbar (defensiv)
 *
 * Berechnung:
 *  - Derselbe Zeitpunkt, in der Ziel-Zone dargestellt
 *    (DateTimeImmutable::setTimezone) — die UTC-Epoch bleibt gleich.
 *
 * @implements Stage<Timestamp, ConversionResult>
 */
final class ZoneConversionStage implements Stage
{
    private readonly DateTimeZone $targetZone;

    public function __construct(DateTimeZone|string $targetZone)
    {
        $this->targetZone = Timestamp::resolveZone($targetZone);
    }

    public function name(): string
    {
        return 'Zeitzonen-Umformung';
    }

    public function validate(mixed $input): void
    {
        if (!$input instanceof Timestamp) {
            throw InvalidStageInputException::forStage($this->name(), Timestamp::class, $input);
        }

        // Defensiv: ohne auflösbare Quell-Zone wäre die Umformung nicht definiert.
        Timestamp::resolveZone($input->zoneName());
    }

    public function apply(mixed $input): mixed
    {
        if (!$input instanceof Timestamp) {
            throw InvalidStageInputException::forStage($this->name(), Timestamp::class, $input);
        }

        return new ConversionResult(
            $input,
            $input->toZone($this->targetZone),
            $this->targetZone->getName(),
        );
    }
}
