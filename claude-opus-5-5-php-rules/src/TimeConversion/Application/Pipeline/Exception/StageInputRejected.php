<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline\Exception;

use App\TimeConversion\Domain\Enum\ConversionStep;
use App\TimeConversion\Domain\Exception\TimeConversionFailed;

/** Stufe 2 hat eine validierte Anfrage bekommen, deren Teile nicht zueinander passen. */
final class StageInputRejected extends TimeConversionFailed
{
    private function __construct(
        public readonly StageInputDefect $defect,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function sourceZoneMismatch(string $declaredZone, string $actualZone): self
    {
        return new self(StageInputDefect::SourceZoneMismatch, sprintf(
            'Quell-instant trägt die Zone "%s", deklariert ist "%s".',
            $actualZone,
            $declaredZone,
        ));
    }

    public static function wallClockMismatch(string $requested, string $actual, string $resolution): self
    {
        return new self(StageInputDefect::WallClockMismatch, sprintf(
            'Quell-instant zeigt die Ortszeit %s, angefragt war %s (Auflösung: %s).',
            $actual,
            $requested,
            $resolution,
        ));
    }

    #[\Override]
    public function step(): ConversionStep
    {
        return ConversionStep::ConvertToTargetZone;
    }
}
