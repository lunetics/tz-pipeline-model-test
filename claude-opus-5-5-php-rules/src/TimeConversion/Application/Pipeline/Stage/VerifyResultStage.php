<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline\Stage;

use App\TimeConversion\Application\Pipeline\ConvertedTimestamp;
use App\TimeConversion\Application\Pipeline\Exception\ResultVerificationFailed;
use App\TimeConversion\Application\Pipeline\VerifiedConversion;

/**
 * Stufe 3 – Ergebnis prüfen. Prüft die Invarianten der Umrechnung und bestimmt, ob und wie weit das
 * Datum über Mitternacht wechselt (bis zu ±2 Kalendertage, weil Offsets von −12 h bis +14 h reichen).
 */
final readonly class VerifyResultStage
{
    private const int SECONDS_PER_DAY = 86_400;

    /** @throws ResultVerificationFailed */
    public function process(ConvertedTimestamp $input): VerifiedConversion
    {
        $this->validate($input);

        $source = $input->validated->sourceMoment;
        $target = $input->targetMoment;

        return new VerifiedConversion(
            $input,
            self::calendarDayNumber($target) - self::calendarDayNumber($source),
            $target->getOffset() - $source->getOffset(),
        );
    }

    /**
     * Invarianten: Quelle und Ziel bezeichnen denselben instant (auf die Mikrosekunde), und das Ziel
     * trägt die angefragte IANA-Zielzone.
     *
     * @throws ResultVerificationFailed
     */
    public function validate(ConvertedTimestamp $input): void
    {
        $source = $input->validated->sourceMoment;
        $target = $input->targetMoment;

        if ($source->format('U.u') !== $target->format('U.u')) {
            throw ResultVerificationFailed::instantChanged(
                $source->format(\DateTimeInterface::RFC3339_EXTENDED),
                $target->format(\DateTimeInterface::RFC3339_EXTENDED),
            );
        }

        $targetZone = $input->validated->targetZone;
        if (!$targetZone->isZoneOf($target)) {
            $actualZone = $target->getTimezone();
            throw ResultVerificationFailed::wrongTargetZone(
                $targetZone->name,
                $actualZone === false ? '(keine)' : $actualZone->getName(),
            );
        }
    }

    /**
     * Fortlaufende Nummer des Kalendertags, den der Moment in seiner Zone zeigt. Ganzzahlig gerechnet,
     * damit auch ein Ergebnis jenseits von Jahr 9999 eine Nummer bekommt; Stufe 4 weist es dann ab.
     */
    private static function calendarDayNumber(\DateTimeImmutable $moment): int
    {
        $wallClockSeconds = $moment->getTimestamp() + $moment->getOffset();
        $day = intdiv($wallClockSeconds, self::SECONDS_PER_DAY);

        // intdiv rundet zur Null; vor 1970 muss der Tag aber nach unten gerundet werden.
        return ($wallClockSeconds % self::SECONDS_PER_DAY) < 0 ? $day - 1 : $day;
    }
}
