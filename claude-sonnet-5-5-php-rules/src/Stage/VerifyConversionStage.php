<?php

declare(strict_types=1);

namespace App\Timezone\Stage;

use App\Timezone\Exception\ConversionVerificationException;
use App\Timezone\Validation\ConvertedInstantValidator;
use App\Timezone\Value\ConvertedInstant;
use App\Timezone\Value\VerifiedConversion;

/** Stufe 3: Ergebnis prüfen (instant erhalten, Offset passt zur Zone) und die Tagesverschiebung berechnen. */
final readonly class VerifyConversionStage
{
    private const int SECONDS_PER_DAY = 86_400;

    public function __construct(private ConvertedInstantValidator $validator = new ConvertedInstantValidator())
    {
    }

    public function __invoke(ConvertedInstant $input): VerifiedConversion
    {
        $this->validator->validate($input);

        if ($input->source->format('U.u') !== $input->target->format('U.u')) {
            throw new ConversionVerificationException('instant hat sich bei der Umformung verändert.');
        }
        $expectedOffset = $input->targetZone->toDateTimeZone()->getOffset($input->target);
        if ($input->target->getOffset() !== $expectedOffset) {
            throw new ConversionVerificationException('Offset des Ziels passt nicht zu den Regeln der Zielzone.');
        }

        return new VerifiedConversion($input->source, $input->target, $input->targetZone, $this->dayShift($input));
    }

    /** Kalendertage zwischen den lokalen Daten, über wall-clock-Sekunden gerechnet (kein Re-Parsen von Datumsstrings). */
    private function dayShift(ConvertedInstant $input): int
    {
        return $this->localDayNumber($input->target) - $this->localDayNumber($input->source);
    }

    private function localDayNumber(\DateTimeImmutable $moment): int
    {
        return (int) floor(($moment->getTimestamp() + $moment->getOffset()) / self::SECONDS_PER_DAY);
    }
}
