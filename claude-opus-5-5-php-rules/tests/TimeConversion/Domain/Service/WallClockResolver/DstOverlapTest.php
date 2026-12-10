<?php

declare(strict_types=1);

namespace App\Tests\TimeConversion\Domain\Service\WallClockResolver;

use App\Tests\Harness\Test;
use App\Tests\Harness\TestCase;
use App\TimeConversion\Domain\Enum\OverlapPolicy;
use App\TimeConversion\Domain\Enum\WallClockResolution;
use App\TimeConversion\Domain\Exception\AmbiguousLocalTime;

/** DST overlap (core/time Gebot 7): Ortszeiten, die es zweimal gibt; Grenzen halboffen. */
final class DstOverlapTest extends TestCase
{
    #[Test]
    public function rejectsAWallClockInsideTheFallBackOverlapAndNamesBothInstants(): void
    {
        $error = $this->assertThrows(AmbiguousLocalTime::class, static fn() => ResolverFixture::resolve(
            '2026-10-25 02:30:00',
            'Europe/Berlin',
        ));

        $this->assertSame('2026-10-25T02:30:00+02:00', $error->earlier->format(DATE_RFC3339));
        $this->assertSame('2026-10-25T02:30:00+01:00', $error->later->format(DATE_RFC3339));
        $this->assertSame(3600, $error->later->getTimestamp() - $error->earlier->getTimestamp());
    }

    #[Test]
    public function treatsTheOverlapAsHalfOpen(): void
    {
        $this->assertSame('2026-10-25T01:59:59+02:00', ResolverFixture::resolveToRfc3339(
            '2026-10-25 01:59:59',
            'Europe/Berlin',
        ));
        $this->assertThrows(AmbiguousLocalTime::class, static fn() => ResolverFixture::resolve(
            '2026-10-25 02:00:00',
            'Europe/Berlin',
        ));
        $this->assertThrows(AmbiguousLocalTime::class, static fn() => ResolverFixture::resolve(
            '2026-10-25 02:59:59',
            'Europe/Berlin',
        ));
        $this->assertSame('2026-10-25T03:00:00+01:00', ResolverFixture::resolveToRfc3339(
            '2026-10-25 03:00:00',
            'Europe/Berlin',
        ));
    }

    #[Test]
    public function picksTheEarlierOrLaterInstanceAsAsked(): void
    {
        $earlier = ResolverFixture::resolve('2026-10-25 02:30:00', 'Europe/Berlin', overlap: OverlapPolicy::Earlier);
        $later = ResolverFixture::resolve('2026-10-25 02:30:00', 'Europe/Berlin', overlap: OverlapPolicy::Later);

        $this->assertSame(1_792_888_200, $earlier->moment->getTimestamp());
        $this->assertSame(WallClockResolution::EarlierOfOverlap, $earlier->resolution);
        $this->assertSame(1_792_891_800, $later->moment->getTimestamp());
        $this->assertSame(WallClockResolution::LaterOfOverlap, $later->resolution);
    }

    #[Test]
    public function handlesTheSouthernHemisphereWhereAprilFallsBack(): void
    {
        $error = $this->assertThrows(AmbiguousLocalTime::class, static fn() => ResolverFixture::resolve(
            '2026-04-05 02:30:00',
            'Australia/Sydney',
        ));

        $this->assertSame('2026-04-05T02:30:00+11:00', $error->earlier->format(DATE_RFC3339));
        $this->assertSame('2026-04-05T02:30:00+10:00', $error->later->format(DATE_RFC3339));
    }
}
