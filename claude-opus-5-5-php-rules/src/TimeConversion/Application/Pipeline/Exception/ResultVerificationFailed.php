<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline\Exception;

use App\TimeConversion\Domain\Enum\ConversionStep;
use App\TimeConversion\Domain\Exception\TimeConversionFailed;

/** Das umgeformte Ergebnis verletzt eine Invariante der Umrechnung. */
final class ResultVerificationFailed extends TimeConversionFailed
{
    private function __construct(
        public readonly VerificationDefect $defect,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function instantChanged(string $source, string $target): self
    {
        return new self(VerificationDefect::InstantChanged, sprintf(
            'Ziel %s bezeichnet einen anderen Moment als Quelle %s.',
            $target,
            $source,
        ));
    }

    public static function wrongTargetZone(string $expectedZone, string $actualZone): self
    {
        return new self(VerificationDefect::WrongTargetZone, sprintf(
            'Ziel trägt die Zone "%s", angefragt war "%s".',
            $actualZone,
            $expectedZone,
        ));
    }

    #[\Override]
    public function step(): ConversionStep
    {
        return ConversionStep::VerifyResult;
    }
}
