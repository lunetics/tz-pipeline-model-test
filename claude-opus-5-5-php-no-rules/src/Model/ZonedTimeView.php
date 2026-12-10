<?php

declare(strict_types=1);

namespace TzPipeline\Model;

/** Ausgabefertige Darstellung eines Zeitpunkts in einer Zone (Teil des Reports). */
final readonly class ZonedTimeView
{
    /**
     * @param string $iso8601      z. B. "2024-03-31T03:30:00+02:00"
     * @param string $zone         IANA-Name, z. B. "Europe/Berlin"
     * @param string $abbreviation z. B. "CEST" (oder "+0530", falls die Zone keine Abkürzung hat)
     * @param string $utcOffset    z. B. "+02:00"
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
