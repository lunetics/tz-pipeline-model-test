<?php

declare(strict_types=1);

namespace TzPipeline\Stage;

use DateTimeZone;
use TzPipeline\Error\ErrorCode;
use TzPipeline\Error\VerificationException;
use TzPipeline\Model\ConvertedTime;
use TzPipeline\Model\VerifiedConversion;
use TzPipeline\Time\CalendarDays;
use TzPipeline\Time\SupportedYears;
use TzPipeline\Time\TimeZoneCatalog;

/**
 * Stage 3 – verify result.
 *
 *  (b) validate(): all involved zones are rule-based IANA zones
 *  (a) compute():  recompute the invariants of the result independently:
 *                  1. the same absolute instant (seconds + microseconds)
 *                  2. the result lies in the requested target zone
 *                  3. the stated day shift matches the calendar data
 *                  4. the target year within the supported range (e.g. 9999-12-31 → 10000-01-01)
 */
final class ResultVerificationStage
{
    public function __construct(
        private readonly TimeZoneCatalog $zones = new TimeZoneCatalog(),
    ) {
    }

    /** @throws VerificationException */
    public function apply(ConvertedTime $input): VerifiedConversion
    {
        $this->validate($input);

        return $this->compute($input);
    }

    /** @throws VerificationException */
    public function validate(ConvertedTime $input): void
    {
        $this->requireRegionZone($input->sourceTime->getTimezone(), 'Quellzone');
        $this->requireRegionZone($input->targetTime->getTimezone(), 'Zielzone des Ergebnisses');
        $this->requireRegionZone($input->requestedTargetZone, 'Angeforderte Zielzone');
    }

    private function compute(ConvertedTime $input): VerifiedConversion
    {
        $source = $input->sourceTime;
        $target = $input->targetTime;

        if ($source->format('U.u') !== $target->format('U.u')) {
            throw new VerificationException(
                ErrorCode::InstantMismatch,
                sprintf(
                    'Ergebnis %s beschreibt nicht denselben Zeitpunkt wie die Eingabe %s.',
                    $target->format(DATE_ATOM),
                    $source->format(DATE_ATOM),
                ),
            );
        }

        $actualZone = $target->getTimezone()->getName();
        $requestedZone = $input->requestedTargetZone->getName();
        if ($actualZone !== $requestedZone) {
            throw new VerificationException(
                ErrorCode::TargetZoneMismatch,
                sprintf('Ergebnis liegt in "%s", angefordert war "%s".', $actualZone, $requestedZone),
            );
        }

        $expectedShift = CalendarDays::between($source, $target);
        if ($input->dayShift !== $expectedShift) {
            throw new VerificationException(
                ErrorCode::DayShiftMismatch,
                sprintf('Tagesverschiebung %+d angegeben, aus den Kalenderdaten folgt %+d.', $input->dayShift, $expectedShift),
            );
        }

        if (!SupportedYears::contains($target)) {
            throw new VerificationException(
                ErrorCode::YearOutOfRange,
                sprintf(
                    'Ergebnis %s liegt außerhalb des unterstützten Jahresbereichs %s (Datumsüberlauf).',
                    $target->format(DATE_ATOM),
                    SupportedYears::describe(),
                ),
            );
        }

        return new VerifiedConversion($source, $target, $input->dayShift, $input->localTimeKind);
    }

    private function requireRegionZone(DateTimeZone $zone, string $field): void
    {
        if (!$this->zones->isRegionZone($zone)) {
            throw new VerificationException(
                ErrorCode::UnsupportedTimeZoneType,
                sprintf('%s "%s" ist keine regelbasierte IANA-Zone.', $field, $zone->getName()),
            );
        }
    }
}
