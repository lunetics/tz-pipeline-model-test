<?php

declare(strict_types=1);

namespace App\Tests\TimeConversion\Domain\Service\WallClockResolver;

use App\Tests\Harness\Test;
use App\Tests\Harness\TestCase;
use App\TimeConversion\Domain\Enum\GapPolicy;
use App\TimeConversion\Domain\Enum\OverlapPolicy;
use App\TimeConversion\Domain\Enum\WallClockResolution;

final class UnambiguousWallClockTest extends TestCase
{
    #[Test]
    public function resolvesAnUnambiguousWallClockRegardlessOfPolicies(): void
    {
        foreach ([
            [GapPolicy::Reject,       OverlapPolicy::Reject],
            [GapPolicy::ShiftForward, OverlapPolicy::Later],
        ] as [$gap, $overlap]) {
            $resolved = ResolverFixture::resolve('2026-07-15 14:00:00', 'Europe/Berlin', $gap, $overlap);
            $this->assertSame('2026-07-15T14:00:00+02:00', $resolved->moment->format(DATE_RFC3339));
            $this->assertSame(WallClockResolution::Unique, $resolved->resolution);
        }
    }

    #[Test]
    public function returnsTheMomentInTheSourceZoneItself(): void
    {
        $resolved = ResolverFixture::resolve('2026-07-15 14:00:00', 'Europe/Berlin');

        $timezone = $resolved->moment->getTimezone();
        $this->assertSame('Europe/Berlin', $timezone === false ? null : $timezone->getName());
    }

    #[Test]
    public function resolvesEveryWallClockInAZoneWithoutTransitions(): void
    {
        $this->assertSame('2026-03-29T02:30:00+00:00', ResolverFixture::resolveToRfc3339('2026-03-29 02:30:00', 'UTC'));
        $this->assertSame('2026-10-25T02:30:00+09:00', ResolverFixture::resolveToRfc3339(
            '2026-10-25 02:30:00',
            'Asia/Tokyo',
        ));
    }
}
