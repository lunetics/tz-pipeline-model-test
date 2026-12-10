<?php

declare(strict_types=1);

namespace TzPipeline;

use DateTimeImmutable;
use DateTimeZone;

/** Rohe, unvalidierte Eingabe. */
final readonly class RawRequest
{
    public function __construct(
        public string $timestamp,
        public string $sourceZone,
        public string $targetZone,
    ) {}
}

/** Validierte Eingabe: eindeutiger Zeitpunkt in Zone A plus Zielzone. */
final readonly class ValidatedRequest
{
    public function __construct(
        public DateTimeImmutable $source,
        public DateTimeZone $targetZone,
    ) {}
}

/** Umgerechneter Zeitpunkt. */
final readonly class Conversion
{
    public function __construct(
        public DateTimeImmutable $source,
        public DateTimeImmutable $target,
    ) {}

    /** Kalendertage-Differenz Ziel minus Quelle (lokale Daten), z. B. +1 bei Mitternachtsüberlauf. */
    public function dayShift(): int
    {
        $a = new DateTimeImmutable($this->source->format('Y-m-d'), new \DateTimeZone('UTC'));
        $b = new DateTimeImmutable($this->target->format('Y-m-d'), new \DateTimeZone('UTC'));
        return (int) $a->diff($b)->format('%r%a');
    }
}

/** Endergebnis der Pipeline. */
final readonly class ConversionResult
{
    public function __construct(
        public string $text,
        public string $isoTarget,
        public int $dayShift,
    ) {}
}
