<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline\Stage;

use App\TimeConversion\Application\Pipeline\ConvertedTimestamp;
use App\TimeConversion\Application\Pipeline\Exception\StageInputRejected;
use App\TimeConversion\Application\Pipeline\ValidatedRequest;
use App\TimeConversion\Domain\Enum\WallClockResolution;
use App\TimeConversion\Domain\ValueObject\LocalDateTime;

/**
 * Stufe 2 – in die Zielzone umformen. Der instant bleibt, nur seine Darstellung wechselt die Zone;
 * es wird nichts addiert, also gibt es hier weder duration noch calendar step (core/time Gebot 6).
 */
final readonly class ConvertToTargetZoneStage
{
    /** @throws StageInputRejected */
    public function process(ValidatedRequest $input): ConvertedTimestamp
    {
        $this->validate($input);

        return new ConvertedTimestamp($input, $input->targetZone->convert($input->sourceMoment));
    }

    /**
     * Vorbedingungen: Der Quell-instant trägt die deklarierte IANA-Quellzone, nicht nur einen gleich
     * großen Offset (php/idioms Gebot 24), und zeigt dort die angefragte Ortszeit – oder, nach einer
     * Verschiebung über eine Lücke, eine spätere.
     *
     * @throws StageInputRejected
     */
    public function validate(ValidatedRequest $input): void
    {
        if (!$input->sourceZone->isZoneOf($input->sourceMoment)) {
            $actualZone = $input->sourceMoment->getTimezone();
            throw StageInputRejected::sourceZoneMismatch(
                $input->sourceZone->name,
                $actualZone === false ? '(keine)' : $actualZone->getName(),
            );
        }

        $shownWallClock = LocalDateTime::ofMoment($input->sourceMoment);
        $consistent = match ($input->resolution) {
            WallClockResolution::ShiftedForwardOverGap => $shownWallClock->isAfter($input->requestedWallClock),
            WallClockResolution::Unique,
            WallClockResolution::EarlierOfOverlap,
            WallClockResolution::LaterOfOverlap,
                => $shownWallClock->equals($input->requestedWallClock),
        };
        if (!$consistent) {
            throw StageInputRejected::wallClockMismatch(
                $input->requestedWallClock->toString(),
                $shownWallClock->toString(),
                $input->resolution->label(),
            );
        }
    }
}
