<?php

declare(strict_types=1);

namespace App\Timezone\Pipeline\Stage;

use App\Timezone\Domain\Exception\ResultMismatchException;
use App\Timezone\Domain\Model\Timestamp;
use App\Timezone\Domain\Model\ZoneName;

/**
 * Stufe 3 — Ergebnis prüfen: Umformen erhält den instant (Verschieben wäre
 * ein anderer Fehler) und der Wert liegt in der Zielzone.
 */
final class VerifyResultStage
{
    public function __invoke(Timestamp $original, Timestamp $converted, ZoneName $targetZone): Timestamp
    {
        $this->validate($original, $converted, $targetZone);

        return $converted;
    }

    /**
     * (b) Validierung: die beiden Invarianten des Umformens.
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
