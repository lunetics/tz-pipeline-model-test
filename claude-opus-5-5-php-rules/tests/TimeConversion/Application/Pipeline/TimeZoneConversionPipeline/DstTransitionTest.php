<?php

declare(strict_types=1);

namespace App\Tests\TimeConversion\Application\Pipeline\TimeZoneConversionPipeline;

use App\Tests\Harness\Test;
use App\Tests\Harness\TestCase;
use App\Tests\TimeConversion\Application\Pipeline\PipelineFixture;
use App\TimeConversion\Domain\Enum\ConversionStep;
use App\TimeConversion\Domain\Enum\GapPolicy;
use App\TimeConversion\Domain\Enum\OverlapPolicy;
use App\TimeConversion\Domain\Exception\AmbiguousLocalTime;
use App\TimeConversion\Domain\Exception\NonexistentLocalTime;

/** Required category "DST/summer-time transition", in the source zone as well as in the target zone. */
final class DstTransitionTest extends TestCase
{
    #[Test]
    public function springForwardGapInTheSourceIsRejectedUnlessAPolicyIsChosen(): void
    {
        $error = $this->assertThrows(NonexistentLocalTime::class, static fn() => PipelineFixture::run(
            '2026-03-29 02:30:00',
            'Europe/Berlin',
            'America/New_York',
        ));
        $this->assertSame(ConversionStep::ValidateInput, $error->step());

        $shifted = PipelineFixture::run(
            '2026-03-29 02:30:00',
            'Europe/Berlin',
            'America/New_York',
            GapPolicy::ShiftForward,
        );
        $this->assertSame('2026-03-29T03:30:00+02:00[Europe/Berlin]', $shifted->source);
        $this->assertSame('2026-03-28T21:30:00-04:00[America/New_York]', $shifted->target);
        $this->assertSame(-1, $shifted->calendarDayShift);
    }

    #[Test]
    public function fallBackOverlapInTheSourceIsRejectedUnlessAPolicyIsChosen(): void
    {
        $this->assertThrows(AmbiguousLocalTime::class, static fn() => PipelineFixture::run(
            '2026-10-25 02:30:00',
            'Europe/Berlin',
            'UTC',
        ));

        $earlier = PipelineFixture::run('2026-10-25 02:30:00', 'Europe/Berlin', 'UTC', overlap: OverlapPolicy::Earlier);
        $later = PipelineFixture::run('2026-10-25 02:30:00', 'Europe/Berlin', 'UTC', overlap: OverlapPolicy::Later);
        $this->assertSame('2026-10-25T00:30:00Z', $earlier->instantUtc);
        $this->assertSame('2026-10-25T01:30:00Z', $later->instantUtc);
    }

    #[Test]
    public function targetInsideItsOverlapKeepsBothInstantsApartByOffset(): void
    {
        $first = PipelineFixture::run('2026-10-25 00:30:00', 'UTC', 'Europe/Berlin');
        $second = PipelineFixture::run('2026-10-25 01:30:00', 'UTC', 'Europe/Berlin');

        $this->assertSame('2026-10-25T02:30:00+02:00[Europe/Berlin]', $first->target);
        $this->assertSame('2026-10-25T02:30:00+01:00[Europe/Berlin]', $second->target);
    }

    #[Test]
    public function transitionInstantMapsToTheFirstWallClockAfterTheGap(): void
    {
        $this->assertSame(
            '2026-03-29T01:59:59+01:00[Europe/Berlin]',
            PipelineFixture::run('2026-03-29 00:59:59', 'UTC', 'Europe/Berlin')->target,
        );
        $this->assertSame(
            '2026-03-29T03:00:00+02:00[Europe/Berlin]',
            PipelineFixture::run('2026-03-29 01:00:00', 'UTC', 'Europe/Berlin')->target,
        );
    }

    #[Test]
    public function differentDstCalendarsChangeTheOffsetDifference(): void
    {
        $before = PipelineFixture::run('2026-03-20 12:00:00', 'America/New_York', 'Europe/Berlin');
        $after = PipelineFixture::run('2026-03-30 12:00:00', 'America/New_York', 'Europe/Berlin');

        $this->assertSame('2026-03-20T17:00:00+01:00[Europe/Berlin]', $before->target);
        $this->assertSame('2026-03-30T18:00:00+02:00[Europe/Berlin]', $after->target);
    }

    #[Test]
    public function sameWallClockOnConsecutiveDaysAcrossTheSwitchIsTwentyThreeHoursApart(): void
    {
        $saturday = PipelineFixture::run('2026-03-28 12:00:00', 'Europe/Berlin', 'UTC');
        $sunday = PipelineFixture::run('2026-03-29 12:00:00', 'Europe/Berlin', 'UTC');

        $this->assertSame('2026-03-28T11:00:00Z', $saturday->instantUtc);
        $this->assertSame('2026-03-29T10:00:00Z', $sunday->instantUtc);
    }
}
