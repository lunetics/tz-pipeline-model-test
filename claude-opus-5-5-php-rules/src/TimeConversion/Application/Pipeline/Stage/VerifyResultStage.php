<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline\Stage;

use App\TimeConversion\Application\Pipeline\ConvertedTimestamp;
use App\TimeConversion\Application\Pipeline\Exception\ResultVerificationFailed;
use App\TimeConversion\Application\Pipeline\VerifiedConversion;

/**
 * Stage 3 – verify result. Checks the invariants of the conversion and determines whether and how
 * far the date changes over midnight (up to ±2 calendar days, because offsets range from −12 h to +14 h).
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
     * Invariants: source and target denote the same instant (to the microsecond), and the target
     * carries the requested IANA target zone.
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
     * Running number of the calendar day the moment shows in its zone. Computed with integers,
     * so even a result beyond year 9999 gets a number; stage 4 then rejects it.
     */
    private static function calendarDayNumber(\DateTimeImmutable $moment): int
    {
        $wallClockSeconds = $moment->getTimestamp() + $moment->getOffset();
        $day = intdiv($wallClockSeconds, self::SECONDS_PER_DAY);

        // intdiv rounds toward zero; before 1970 the day must round down.
        return ($wallClockSeconds % self::SECONDS_PER_DAY) < 0 ? $day - 1 : $day;
    }
}
