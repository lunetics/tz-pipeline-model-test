<?php

declare(strict_types=1);

namespace App\Tests\TimeConversion\Application\Pipeline\TimeZoneConversionPipeline;

use App\Tests\Harness\Test;
use App\Tests\Harness\TestCase;
use App\Tests\TimeConversion\Application\Pipeline\PipelineFixture;
use App\TimeConversion\Application\Pipeline\Exception\UnrepresentableReason;
use App\TimeConversion\Application\Pipeline\Exception\UnrepresentableResult;
use App\TimeConversion\Domain\Enum\ConversionStep;

/** Pflichtkategorie „Datumsüberlauf (Mitternacht)“: Tages-, Monats-, Jahres- und Bereichswechsel. */
final class MidnightRolloverTest extends TestCase
{
    #[Test]
    public function rollsOverIntoTheNextDayAndYear(): void
    {
        $result = PipelineFixture::run('2026-12-31 23:30:00', 'Europe/Berlin', 'Asia/Tokyo');

        $this->assertSame('2027-01-01T07:30:00+09:00[Asia/Tokyo]', $result->target);
        $this->assertSame(1, $result->calendarDayShift);
    }

    #[Test]
    public function rollsBackIntoThePreviousDayAndYear(): void
    {
        $result = PipelineFixture::run('2026-01-01 00:30:00', 'Europe/Berlin', 'America/Los_Angeles');

        $this->assertSame('2025-12-31T15:30:00-08:00[America/Los_Angeles]', $result->target);
        $this->assertSame(-1, $result->calendarDayShift);
    }

    #[Test]
    public function exactMidnightInTheSourceIsThePreviousDayFurtherWest(): void
    {
        $result = PipelineFixture::run('2026-07-15 00:00:00', 'Europe/Berlin', 'UTC');

        $this->assertSame('2026-07-14T22:00:00+00:00[UTC]', $result->target);
        $this->assertSame(-1, $result->calendarDayShift);
    }

    #[Test]
    public function respectsLeapYearsWhenRollingIntoMarch(): void
    {
        $leap = PipelineFixture::run('2028-02-28 23:00:00', 'UTC', 'Asia/Tokyo');
        $common = PipelineFixture::run('2027-02-28 23:00:00', 'UTC', 'Asia/Tokyo');

        $this->assertSame('2028-02-29T08:00:00+09:00[Asia/Tokyo]', $leap->target);
        $this->assertSame('2027-03-01T08:00:00+09:00[Asia/Tokyo]', $common->target);
    }

    #[Test]
    public function canSpanTwoCalendarDaysBetweenTheExtremeOffsets(): void
    {
        $result = PipelineFixture::run('2026-06-01 00:30:00', 'Pacific/Kiritimati', 'Pacific/Pago_Pago');

        $this->assertSame('2026-05-30T23:30:00-11:00[Pacific/Pago_Pago]', $result->target);
        $this->assertSame(-2, $result->calendarDayShift);
    }

    #[Test]
    public function rolloverBeyondYear9999AbortsInStepFour(): void
    {
        $error = $this->assertThrows(UnrepresentableResult::class, static fn() => PipelineFixture::run(
            '9999-12-31 23:00:00',
            'UTC',
            'Asia/Tokyo',
        ));

        $this->assertSame(UnrepresentableReason::YearOutOfRange, $error->reason);
        $this->assertSame(ConversionStep::FormatOutput, $error->step());
    }
}
