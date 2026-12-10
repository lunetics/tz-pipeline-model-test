<?php

declare(strict_types=1);

namespace TimePipeline\Exception;

/**
 * The instant (UTC epoch) was not preserved during the timezone
 * conversion — the invariant of the whole pipeline.
 */
final class InstantMismatchException extends ResultValidationException
{
    public function __construct(int $sourceEpoch, int $convertedEpoch)
    {
        parent::__construct(sprintf(
            'Zeitpunkt bei der Umformung nicht bewahrt: Quelle = %d, Ergebnis = %d (UTC-Epoch-Sekunden).',
            $sourceEpoch,
            $convertedEpoch,
        ));
    }
}
