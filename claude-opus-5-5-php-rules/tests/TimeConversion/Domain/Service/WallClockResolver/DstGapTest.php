<?php

declare(strict_types=1);

namespace App\Tests\TimeConversion\Domain\Service\WallClockResolver;

use App\Tests\Harness\Test;
use App\Tests\Harness\TestCase;
use App\TimeConversion\Domain\Enum\GapPolicy;
use App\TimeConversion\Domain\Enum\WallClockResolution;
use App\TimeConversion\Domain\Exception\NonexistentLocalTime;

/** DST gap (core/time rules 5 and 7): wall clocks that do not exist; boundaries half-open. */
final class DstGapTest extends TestCase
{
    #[Test]
    public function rejectsAWallClockInsideTheSpringForwardGap(): void
    {
        $error = $this->assertThrows(NonexistentLocalTime::class, static fn() => ResolverFixture::resolve(
            '2026-03-29 02:30:00',
            'Europe/Berlin',
        ));

        $this->assertSame('2026-03-29 02:00:00', $error->gapStart->toString());
        $this->assertSame('2026-03-29 03:00:00', $error->gapEnd->toString());
        $this->assertSame('Europe/Berlin', $error->zone->name);
        $this->assertSame('2026-03-29 02:30:00', $error->wallClock->toString());
    }

    #[Test]
    public function treatsTheGapAsHalfOpen(): void
    {
        $this->assertSame('2026-03-29T01:59:59+01:00', ResolverFixture::resolveToRfc3339(
            '2026-03-29 01:59:59',
            'Europe/Berlin',
        ));
        $this->assertThrows(NonexistentLocalTime::class, static fn() => ResolverFixture::resolve(
            '2026-03-29 02:00:00',
            'Europe/Berlin',
        ));
        $this->assertThrows(NonexistentLocalTime::class, static fn() => ResolverFixture::resolve(
            '2026-03-29 02:59:59',
            'Europe/Berlin',
        ));
        $this->assertSame('2026-03-29T03:00:00+02:00', ResolverFixture::resolveToRfc3339(
            '2026-03-29 03:00:00',
            'Europe/Berlin',
        ));
    }

    #[Test]
    public function shiftsForwardByTheLengthOfTheGapWhenAsked(): void
    {
        $resolved = ResolverFixture::resolve('2026-03-29 02:30:00', 'Europe/Berlin', GapPolicy::ShiftForward);

        $this->assertSame('2026-03-29T03:30:00+02:00', $resolved->moment->format(DATE_RFC3339));
        $this->assertSame(1_774_747_800, $resolved->moment->getTimestamp());
        $this->assertSame(WallClockResolution::ShiftedForwardOverGap, $resolved->resolution);
    }

    #[Test]
    public function handlesAThirtyMinuteShift(): void
    {
        $error = $this->assertThrows(NonexistentLocalTime::class, static fn() => ResolverFixture::resolve(
            '2026-10-04 02:15:00',
            'Australia/Lord_Howe',
        ));
        $this->assertSame('2026-10-04 02:30:00', $error->gapEnd->toString());

        $shifted = ResolverFixture::resolve('2026-10-04 02:15:00', 'Australia/Lord_Howe', GapPolicy::ShiftForward);
        $this->assertSame('2026-10-04T02:45:00+11:00', $shifted->moment->format(DATE_RFC3339));
    }

    #[Test]
    public function handlesADayThatHasNoMidnight(): void
    {
        $error = $this->assertThrows(NonexistentLocalTime::class, static fn() => ResolverFixture::resolve(
            '2026-09-06 00:00:00',
            'America/Santiago',
        ));

        $this->assertSame('2026-09-06 00:00:00', $error->gapStart->toString());
        $this->assertSame('2026-09-06 01:00:00', $error->gapEnd->toString());
        $this->assertSame('2026-09-06T01:00:00-03:00', ResolverFixture::resolveToRfc3339(
            '2026-09-06 01:00:00',
            'America/Santiago',
        ));
    }

    #[Test]
    public function handlesACalendarDaySkippedEntirely(): void
    {
        $error = $this->assertThrows(NonexistentLocalTime::class, static fn() => ResolverFixture::resolve(
            '2011-12-30 12:00:00',
            'Pacific/Apia',
        ));

        $this->assertSame('2011-12-30 00:00:00', $error->gapStart->toString());
        $this->assertSame('2011-12-31 00:00:00', $error->gapEnd->toString());
    }
}
