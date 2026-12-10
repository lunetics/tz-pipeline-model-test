<?php

declare(strict_types=1);

namespace App\Timezone\Pipeline\Stage;

use App\Timezone\Domain\Exception\ResultMismatchException;
use App\Timezone\Domain\Model\Timestamp;
use App\Timezone\Domain\Model\ZoneName;

/**
 * Stage 3 — verify result: conversion preserves the instant (shifting would
 * be a different error) and the value lies in the target zone.
 */
final class VerifyResultStage
{
    public function __invoke(Timestamp $original, Timestamp $converted, ZoneName $targetZone): Timestamp
    {
        $this->validate($original, $converted, $targetZone);

        return $converted;
    }

    /**
     * (b) Validation: the two invariants of the conversion.
     */
    private function validate(Timestamp $original, Timestamp $converted, ZoneName $targetZone): void
    {
        if ($original->getTimestamp() !== $converted->getTimestamp()) {
            throw new ResultMismatchException(sprintf(
                'Umformen hat den instant verschoben: %d → %d.',
                $original->getTimestamp(),
                $converted->getTimestamp(),
            ));
        }

        if ($converted->zoneName() !== $targetZone->toString()) {
            throw new ResultMismatchException(sprintf(
                'Ergebnis liegt in Zone „%s", erwartet wird „%s".',
                $converted->zoneName(),
                $targetZone->toString(),
            ));
        }
    }
}
