<?php

declare(strict_types=1);

namespace App\Timezone\Pipeline\Stage;

use App\Timezone\Domain\Exception\EmptyInputException;
use App\Timezone\Domain\Model\Timestamp;
use App\Timezone\Domain\Model\ZoneName;

/**
 * Stage 2 — convert into the target zone: the same instant in zone B, with
 * a different wall-clock time and a different offset.
 */
final class ConvertToTargetZoneStage
{
    public function __invoke(Timestamp $timestamp, ZoneName $targetZone): Timestamp
    {
        $this->validate($targetZone);

        return $timestamp->inZone($targetZone->toDateTimeZone());
    }

    /**
     * (b) Validation of the stage input. The instant is a VO validated by
     * stage 1 and is not re-interpreted (core/design rule 4);
     * the check keeps the stage contract independent.
     */
    private function validate(ZoneName $targetZone): void
    {
        if ($targetZone->toString() === '') {
            throw new EmptyInputException('Zielzone');
        }
    }
}
