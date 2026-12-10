<?php

declare(strict_types=1);

namespace TimePipeline\Exception;

/**
 * Der Zeitpunkt (UTC-Epoch) wurde bei der Zeitzonen-Umformung nicht
 * bewahrt — das Invariante der ganzen Pipeline.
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
