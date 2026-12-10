<?php

declare(strict_types=1);

namespace TzPipeline\Stage;

use DateTimeZone;
use TzPipeline\Error\ConversionException;
use TzPipeline\Error\ErrorCode;
use TzPipeline\Model\ConvertedTime;
use TzPipeline\Model\ValidatedRequest;
use TzPipeline\Time\CalendarDays;
use TzPipeline\Time\SupportedYears;
use TzPipeline\Time\TimeZoneCatalog;

/**
 * Stufe 2 – in die Zielzone umformen.
 *
 *  (b) validate(): Quell- und Zielzone sind regelbasierte IANA-Zonen,
 *                  Quelljahr im unterstützten Bereich
 *  (a) compute():  denselben Zeitpunkt in Zone B darstellen und die
 *                  Kalendertags-Verschiebung (Mitternachtsüberlauf) bestimmen
 */
final class ZoneConversionStage
{
    public function __construct(
        private readonly TimeZoneCatalog $zones = new TimeZoneCatalog(),
    ) {
    }

    /** @throws ConversionException */
    public function apply(ValidatedRequest $input): ConvertedTime
    {
        $this->validate($input);

        return $this->compute($input);
    }

    /** @throws ConversionException */
    public function validate(ValidatedRequest $input): void
    {
        $this->requireRegionZone($input->sourceTime->getTimezone(), 'Quellzone');
        $this->requireRegionZone($input->targetZone, 'Zielzone');
        if (!SupportedYears::contains($input->sourceTime)) {
            throw new ConversionException(
                ErrorCode::YearOutOfRange,
                sprintf('Quelljahr %s liegt außerhalb von %s.', $input->sourceTime->format('Y'), SupportedYears::describe()),
            );
        }
    }

    private function compute(ValidatedRequest $input): ConvertedTime
    {
        $targetTime = $input->sourceTime->setTimezone($input->targetZone);

        return new ConvertedTime(
            sourceTime: $input->sourceTime,
            targetTime: $targetTime,
            requestedTargetZone: $input->targetZone,
            dayShift: CalendarDays::between($input->sourceTime, $targetTime),
            localTimeKind: $input->localTimeKind,
        );
    }

    private function requireRegionZone(DateTimeZone $zone, string $field): void
    {
        if (!$this->zones->isRegionZone($zone)) {
            throw new ConversionException(
                ErrorCode::UnsupportedTimeZoneType,
                sprintf('%s "%s" ist keine regelbasierte IANA-Zone; Sommerzeit wäre nicht berechenbar.', $field, $zone->getName()),
            );
        }
    }
}
