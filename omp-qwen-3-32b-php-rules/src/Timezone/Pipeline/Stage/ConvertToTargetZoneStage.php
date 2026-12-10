<?php

declare(strict_types=1);

namespace App\Timezone\Pipeline\Stage;

use App\Timezone\Domain\Exception\EmptyInputException;
use App\Timezone\Domain\Model\Timestamp;
use App\Timezone\Domain\Model\ZoneName;

/**
 * Stufe 2 — Umformen in die Zielzone: derselbe instant in Zone B, mit
 * anderer wall-clock time und anderem Offset.
 */
final class ConvertToTargetZoneStage
{
    public function __invoke(Timestamp $timestamp, ZoneName $targetZone): Timestamp
    {
        $this->validate($targetZone);

        return $timestamp->inZone($targetZone->toDateTimeZone());
    }

    /**
     * (b) Validierung der Stufeneingabe. Der instant ist durch Stufe 1
     * geprüfter VO und wird nicht erneut gedeutet (core/design Gebot 4);
     * die Prüfung hält den Stufenvertrag eigenständig.
     */
    private function validate(ZoneName $targetZone): void
    {
        if ($targetZone->toString() === '') {
            throw new EmptyInputException('Zielzone');
        }
    }
}
