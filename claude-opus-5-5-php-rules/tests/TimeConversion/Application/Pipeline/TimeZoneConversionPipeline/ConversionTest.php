<?php

declare(strict_types=1);

namespace App\Tests\TimeConversion\Application\Pipeline\TimeZoneConversionPipeline;

use App\Tests\Harness\Test;
use App\Tests\Harness\TestCase;
use App\Tests\TimeConversion\Application\Pipeline\PipelineFixture;
use App\TimeConversion\Domain\Enum\WallClockResolution;

/** Der Normalfall der ganzen Kette: Zone A hinein, Zone B heraus. */
final class ConversionTest extends TestCase
{
    #[Test]
    public function convertsALocalTimeIntoTheTargetZone(): void
    {
        $result = PipelineFixture::run('2026-07-15 14:00:00', 'Europe/Berlin', 'America/New_York');

        $this->assertSame('2026-07-15 14:00:00', $result->requestedWallClock);
        $this->assertSame('2026-07-15T14:00:00+02:00[Europe/Berlin]', $result->source);
        $this->assertSame('2026-07-15T08:00:00-04:00[America/New_York]', $result->target);
        $this->assertSame('2026-07-15T12:00:00Z', $result->instantUtc);
        $this->assertSame(0, $result->calendarDayShift);
        $this->assertSame(-6 * 3600, $result->offsetDifferenceSeconds);
        $this->assertSame(WallClockResolution::Unique, $result->resolution);
    }

    #[Test]
    public function convertingIntoTheSourceZoneChangesNothing(): void
    {
        $result = PipelineFixture::run('2026-07-15 14:00:00', 'Asia/Kolkata', 'Asia/Kolkata');

        $this->assertSame($result->source, $result->target);
        $this->assertSame('2026-07-15T14:00:00+05:30[Asia/Kolkata]', $result->target);
        $this->assertSame(0, $result->offsetDifferenceSeconds);
    }
}
