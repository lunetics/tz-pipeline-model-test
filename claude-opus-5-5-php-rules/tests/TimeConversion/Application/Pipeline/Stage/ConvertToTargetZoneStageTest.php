<?php

declare(strict_types=1);

namespace App\Tests\TimeConversion\Application\Pipeline\Stage;

use App\Tests\Harness\Test;
use App\Tests\Harness\TestCase;
use App\Tests\TimeConversion\Application\Pipeline\PipelineFixture;
use App\TimeConversion\Application\Pipeline\Exception\StageInputDefect;
use App\TimeConversion\Application\Pipeline\Exception\StageInputRejected;
use App\TimeConversion\Application\Pipeline\Stage\ConvertToTargetZoneStage;
use App\TimeConversion\Application\Pipeline\ValidatedRequest;
use App\TimeConversion\Domain\Enum\ConversionStep;
use App\TimeConversion\Domain\Enum\GapPolicy;
use App\TimeConversion\Domain\Enum\WallClockResolution;

final class ConvertToTargetZoneStageTest extends TestCase
{
    #[Test]
    public function changesTheZoneButKeepsTheInstant(): void
    {
        $validated = PipelineFixture::validated('2026-07-15 14:00:00', 'Europe/Berlin', 'America/New_York');

        $converted = (new ConvertToTargetZoneStage())->process($validated);

        $this->assertSame('2026-07-15T08:00:00-04:00', $converted->targetMoment->format(DATE_RFC3339));
        $this->assertSame($validated->sourceMoment->getTimestamp(), $converted->targetMoment->getTimestamp());
        $this->assertSame(true, $validated->targetZone->isZoneOf($converted->targetMoment));
    }

    #[Test]
    public function validatorRejectsASourceMomentThatOnlyCarriesAFixedOffset(): void
    {
        $validated = PipelineFixture::validated('2026-07-15 14:00:00', 'Europe/Berlin', 'UTC');
        $tampered = new ValidatedRequest(
            $validated->requestedWallClock,
            $validated->sourceZone,
            $validated->targetZone,
            new \DateTimeImmutable('2026-07-15T14:00:00+02:00'),
            $validated->resolution,
        );

        $error = $this->assertThrows(StageInputRejected::class, static fn() => (new ConvertToTargetZoneStage())->validate(
            $tampered,
        ));

        $this->assertSame(StageInputDefect::SourceZoneMismatch, $error->defect);
        $this->assertSame(ConversionStep::ConvertToTargetZone, $error->step());
    }

    #[Test]
    public function validatorRejectsASourceMomentShowingAnotherWallClock(): void
    {
        $validated = PipelineFixture::validated('2026-07-15 14:00:00', 'Europe/Berlin', 'UTC');
        $tampered = new ValidatedRequest(
            $validated->requestedWallClock,
            $validated->sourceZone,
            $validated->targetZone,
            $validated->sourceMoment->add(new \DateInterval('PT1H')),
            WallClockResolution::Unique,
        );

        $error = $this->assertThrows(StageInputRejected::class, static fn() => (new ConvertToTargetZoneStage())->process(
            $tampered,
        ));

        $this->assertSame(StageInputDefect::WallClockMismatch, $error->defect);
    }

    #[Test]
    public function validatorAcceptsAGapShiftOnlyWhenItMovedForward(): void
    {
        $shifted = PipelineFixture::validated('2026-03-29 02:30:00', 'Europe/Berlin', 'UTC', GapPolicy::ShiftForward);
        $this->assertSame(
            '2026-03-29T01:30:00+00:00',
            (new ConvertToTargetZoneStage())->process($shifted)->targetMoment->format(DATE_RFC3339),
        );

        $notMoved = new ValidatedRequest(
            $shifted->requestedWallClock,
            $shifted->sourceZone,
            $shifted->targetZone,
            $shifted->sourceMoment->sub(new \DateInterval('PT2H')),
            WallClockResolution::ShiftedForwardOverGap,
        );
        $error = $this->assertThrows(StageInputRejected::class, static fn() => (new ConvertToTargetZoneStage())->validate(
            $notMoved,
        ));
        $this->assertSame(StageInputDefect::WallClockMismatch, $error->defect);
    }
}
