<?php

declare(strict_types=1);

namespace TimePipeline\Exception;

/**
 * Der Rohe-Zeit-String passt nicht zum Eingabe-Format — oder würde beim
 * Parsen stillschweigend normalisiert (Datumsüberlauf, Stunde 25,
 * Schaltsekunde, nicht-kanonische Schreibweise).
 */
final class UnparseableTimestampException extends PipelineException
{
    public readonly string $rawTimestamp;
    public readonly string $format;

    public function __construct(string $rawTimestamp, string $format, string $reason = '')
    {
        $this->rawTimestamp = $rawTimestamp;
        $this->format = $format;
        parent::__construct(sprintf(
            'Zeitstempel "%s" passt nicht zum Format "%s"%s.',
            $rawTimestamp,
            $format,
            $reason !== '' ? ' — ' . $reason : '',
        ));
    }
}
