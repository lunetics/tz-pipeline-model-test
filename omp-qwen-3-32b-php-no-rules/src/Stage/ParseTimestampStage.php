<?php

declare(strict_types=1);

namespace TimePipeline\Stage;

use DateTimeImmutable;
use TimePipeline\Dst\DstInspector;
use TimePipeline\Dst\WallClockOccurrence;
use TimePipeline\Exception\EmptyTimestampException;
use TimePipeline\Exception\InvalidStageInputException;
use TimePipeline\Exception\UnparseableTimestampException;
use TimePipeline\Stage;
use TimePipeline\ValueObject\Timestamp;
use TimePipeline\ValueObject\TimestampInput;

/**
 * Stufe 1 — Eingabe validieren und parsen.
 *
 * Eingabe:  TimestampInput (Rohe-Zeit + Name der Quell-Zone A)
 * Ausgabe:  Timestamp (an die Quell-Zone gebunden, mit Provenienz und
 *           DST-Befund der Uhrzeit)
 *
 * Validierung der Eingabe:
 *  - Eingabe ist ein TimestampInput
 *  - Rohe-Zeit ist nicht leer
 *  - Der Zonen-Name ist gültig (InvalidTimezoneException)
 *  - Die Rohe-Zeit parst exakt zum Eingabe-Format; was PHP
 *    normalisieren würde (Datumsüberlauf wie "2026-02-30", Stunde 25,
 *    Schaltsekunde) wird abgelehnt — außer bei DST-Auflösung
 *    (Lücke/Überlappung), die als Plattform-Verhalten akzeptiert und
 *    vermerkt wird.
 *
 * Berechnung:
 *  - Parsen in der Quell-Zone (DateTimeImmutable::createFromFormat)
 *  - Klassifikation der Uhrzeit via DstInspector (Unique / Ambiguous /
 *    Nonexistent) — wird am Zeitstempel mitgeführt.
 *
 * @implements Stage<TimestampInput, Timestamp>
 */
final class ParseTimestampStage implements Stage
{
    private readonly DstInspector $dstInspector;

    public function __construct(
        private readonly string $inputFormat = 'Y-m-d H:i:s',
        ?DstInspector $dstInspector = null,
    ) {
        $this->dstInspector = $dstInspector ?? new DstInspector($inputFormat);
    }

    public function name(): string
    {
        return 'Eingabe-Validierung';
    }

    public function validate(mixed $input): void
    {
        if (!$input instanceof TimestampInput) {
            throw InvalidStageInputException::forStage($this->name(), TimestampInput::class, $input);
        }

        if (trim($input->rawTimestamp) === '') {
            throw new EmptyTimestampException($input->rawTimestamp);
        }

        $this->parseAndBuild($input);
    }

    public function apply(mixed $input): mixed
    {
        return $this->parseAndBuild($input);
    }

    /**
     * Parst die Rohe-Zeit in der Quell-Zone, klassifiziert die Uhrzeit
     * (DST-Befund) und lehnt ab, was PHP stillschweigend normalisieren
     * würde — außer bei DST-Auflösung (Lücke/Überlappung), die als
     * Plattform-Verhalten akzeptiert und vermerkt wird. Wirft bei jedem
     * Problem — auch, wenn apply() ohne vorangehendes validate()
     * aufgerufen wird.
     */
    private function parseAndBuild(mixed $input): Timestamp
    {
        if (!$input instanceof TimestampInput) {
            throw InvalidStageInputException::forStage($this->name(), TimestampInput::class, $input);
        }

        $zone = Timestamp::resolveZone($input->sourceZoneName);

        $parsed = DateTimeImmutable::createFromFormat($this->inputFormat, $input->rawTimestamp, $zone);
        if ($parsed === false) {
            throw new UnparseableTimestampException($input->rawTimestamp, $this->inputFormat);
        }

        $occurrence = $this->dstInspector->classify($input->rawTimestamp, $zone);

        if ($parsed->format($this->inputFormat) !== $input->rawTimestamp && $occurrence === WallClockOccurrence::Unique) {
            throw new UnparseableTimestampException(
                $input->rawTimestamp,
                $this->inputFormat,
                'würde normalisiert (Datumsüberlauf oder nicht-kanonische Schreibweise)',
            );
        }

        return new Timestamp($parsed, $input->rawTimestamp, $occurrence);
    }
}
