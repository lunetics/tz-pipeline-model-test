<?php

declare(strict_types=1);

namespace App\Tests\TimeConversion\Application\Pipeline\Stage;

use App\Tests\Harness\Test;
use App\Tests\Harness\TestCase;
use App\Tests\TimeConversion\Application\Pipeline\PipelineFixture;
use App\TimeConversion\Application\Pipeline\ConvertedTimestamp;
use App\TimeConversion\Application\Pipeline\Exception\ResultVerificationFailed;
use App\TimeConversion\Application\Pipeline\Exception\VerificationDefect;
use App\TimeConversion\Application\Pipeline\Stage\VerifyResultStage;
use App\TimeConversion\Domain\Enum\ConversionStep;

final class VerifyResultStageTest extends TestCase
{
    #[Test]
    public function countsCalendarDaysCrossedAtMidnight(): void
    {
        $cases = [
            ['2026-07-15 14:00:00', 'Europe/Berlin', 'America/New_York', 0],
            ['2026-12-31 23:30:00', 'Europe/Berlin', 'Asia/Tokyo', 1],
            ['2026-01-01 00:30:00', 'Europe/Berlin', 'America/Los_Angeles', -1],
            ['2026-06-01 00:30:00', 'Pacific/Kiritimati', 'Pacific/Pago_Pago', -2],
            ['2026-05-31 23:30:00', 'Pacific/Pago_Pago', 'Pacific/Kiritimati', 2],
        ];
        foreach ($cases as [$timestamp, $source, $target, $expectedShift]) {
            $verified = (new VerifyResultStage())->process(PipelineFixture::converted($timestamp, $source, $target));
            $this->assertSame($expectedShift, $verified->calendarDayShift, "{$timestamp} {$source} → {$target}");
        }
    }

    #[Test]
    public function countsCalendarDaysCorrectlyBefore1970(): void
    {
        $cases = [
            ['1960-01-01 00:30:00', -1],
            ['1960-01-01 12:00:00', 0],
            ['1960-01-01 00:00:00', -1],
            ['1970-01-01 00:30:00', -1],
        ];
        foreach ($cases as [$berlinWallClock, $expectedShift]) {
            $verified = (new VerifyResultStage())->process(PipelineFixture::converted(
                $berlinWallClock,
                'Europe/Berlin',
                'UTC',
            ));
            $this->assertSame($expectedShift, $verified->calendarDayShift, $berlinWallClock);
        }
    }

    #[Test]
    public function reportsTheOffsetDifferenceValidAtThatInstant(): void
    {
        $beforeEuropeSwitches = (new VerifyResultStage())->process(PipelineFixture::converted(
            '2026-03-20 12:00:00',
            'America/New_York',
            'Europe/Berlin',
        ));
        $afterBothSwitched = (new VerifyResultStage())->process(PipelineFixture::converted(
            '2026-03-30 12:00:00',
            'America/New_York',
            'Europe/Berlin',
        ));

        $this->assertSame(5 * 3600, $beforeEuropeSwitches->offsetDifferenceSeconds);
        $this->assertSame(6 * 3600, $afterBothSwitched->offsetDifferenceSeconds);
    }

    #[Test]
    public function validatorRejectsATargetThatIsAnotherInstant(): void
    {
        $converted = PipelineFixture::converted('2026-07-15 14:00:00', 'Europe/Berlin', 'America/New_York');
        $oneSecondLater = new ConvertedTimestamp(
            $converted->validated,
            $converted->targetMoment->add(new \DateInterval('PT1S')),
        );
        $oneMicrosecondLater = new ConvertedTimestamp(
            $converted->validated,
            $converted->targetMoment->setTime(hour: 8, minute: 0, second: 0, microsecond: 1),
        );

        foreach ([$oneSecondLater, $oneMicrosecondLater] as $tampered) {
            $error = $this->assertThrows(ResultVerificationFailed::class, static fn() => (new VerifyResultStage())->validate(
                $tampered,
            ));
            $this->assertSame(VerificationDefect::InstantChanged, $error->defect);
            $this->assertSame(ConversionStep::VerifyResult, $error->step());
        }
    }

    #[Test]
    public function validatorRejectsATargetInAnotherZoneOrInAFixedOffset(): void
    {
        $converted = PipelineFixture::converted('2026-07-15 14:00:00', 'Europe/Berlin', 'America/New_York');
        $wrongZone = new ConvertedTimestamp(
            $converted->validated,
            $converted->targetMoment->setTimezone(new \DateTimeZone('America/Toronto')),
        );
        $fixedOffset = new ConvertedTimestamp(
            $converted->validated,
            $converted->targetMoment->setTimezone(new \DateTimeZone('-04:00')),
        );

        foreach ([$wrongZone, $fixedOffset] as $tampered) {
            $error = $this->assertThrows(ResultVerificationFailed::class, static fn() => (new VerifyResultStage())->process(
                $tampered,
            ));
            $this->assertSame(VerificationDefect::WrongTargetZone, $error->defect);
        }
    }
}
