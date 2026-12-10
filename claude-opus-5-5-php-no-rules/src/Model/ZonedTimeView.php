<?php

declare(strict_types=1);

namespace TzPipeline\Model;

/** Print-ready representation of an instant in a zone (part of the report). */
final readonly class ZonedTimeView
{
    /**
     * @param string $iso8601      e.g. "2024-03-31T03:30:00+02:00"
     * @param string $zone         IANA name, e.g. "Europe/Berlin"
     * @param string $abbreviation e.g. "CEST" (or "+0530" if the zone has no abbreviation)
     * @param string $utcOffset    e.g. "+02:00"
     */
    public function __construct(
        public string $iso8601,
        public string $zone,
        public string $abbreviation,
        public string $utcOffset,
        public bool $isDaylightSavingTime,
    ) {
    }
}
