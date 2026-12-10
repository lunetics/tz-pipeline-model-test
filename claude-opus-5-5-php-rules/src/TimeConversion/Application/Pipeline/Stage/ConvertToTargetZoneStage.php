<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline\Stage;

use App\TimeConversion\Application\Pipeline\ConvertedTimestamp;
use App\TimeConversion\Application\Pipeline\Exception\StageInputRejected;
use App\TimeConversion\Application\Pipeline\ValidatedRequest;
use App\TimeConversion\Domain\Enum\WallClockResolution;
use App\TimeConversion\Domain\ValueObject\LocalDateTime;

/**
 * Stage 2 – convert into the target zone. The instant stays, only its display changes zone;
 * nothing is added, so there is neither duration nor calendar step here (core/time rule 6).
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
     * Preconditions: the source instant carries the declared IANA source zone, not just an equal
     * offset (php/idioms rule 24), and shows the requested wall clock there – or, after a
     * shift over a gap, a later one.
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
