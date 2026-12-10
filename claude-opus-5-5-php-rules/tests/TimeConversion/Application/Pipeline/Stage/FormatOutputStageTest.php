<?php

declare(strict_types=1);

namespace App\Tests\TimeConversion\Application\Pipeline\Stage;

use App\Tests\Harness\Test;
use App\Tests\Harness\TestCase;
use App\Tests\TimeConversion\Application\Pipeline\PipelineFixture;
use App\TimeConversion\Application\Pipeline\Exception\UnrepresentableReason;
use App\TimeConversion\Application\Pipeline\Exception\UnrepresentableResult;
use App\TimeConversion\Application\Pipeline\Stage\FormatOutputStage;
use App\TimeConversion\Domain\Enum\ConversionStep;
use App\TimeConversion\Domain\Enum\WallClockResolution;

final class FormatOutputStageTest extends TestCase
{
    #[Test]
    public function writesRfc9557ForLocalTimesAndUtcWithZForTheInstant(): void
    {
        $formatted = (new FormatOutputStage())->process(PipelineFixture::verified(
            '2026-12-31 23:30:00',
            'Europe/Berlin',
            'Asia/Tokyo',
        ));

        $this->assertSame('2026-12-31 23:30:00', $formatted->requestedWallClock);
        $this->assertSame('2026-12-31T23:30:00+01:00[Europe/Berlin]', $formatted->source);
        $this->assertSame('2027-01-01T07:30:00+09:00[Asia/Tokyo]', $formatted->target);
        $this->assertSame('2026-12-31T22:30:00Z', $formatted->instantUtc);
        $this->assertSame(1, $formatted->calendarDayShift);
        $this->assertSame(8 * 3600, $formatted->offsetDifferenceSeconds);
        $this->assertSame(WallClockResolution::Unique, $formatted->resolution);
    }

    #[Test]
    public function writesNegativeOffsetsAndAUtcTarget(): void
    {
        $formatted = (new FormatOutputStage())->process(PipelineFixture::verified(
            '2026-07-15 08:00:00',
            'America/New_York',
            'UTC',
        ));

        $this->assertSame('2026-07-15T08:00:00-04:00[America/New_York]', $formatted->source);
        $this->assertSame('2026-07-15T12:00:00+00:00[UTC]', $formatted->target);
        $this->assertSame('2026-07-15T12:00:00Z', $formatted->instantUtc);
    }

    #[Test]
    public function validatorRejectsAResultBeyondYear9999(): void
    {
        $verified = PipelineFixture::verified('9999-12-31 23:00:00', 'UTC', 'Asia/Tokyo');

        $error = $this->assertThrows(UnrepresentableResult::class, static fn() => (new FormatOutputStage())->validate(
            $verified,
        ));

        $this->assertSame(UnrepresentableReason::YearOutOfRange, $error->reason);
        $this->assertSame(ConversionStep::FormatOutput, $error->step());
        $this->assertContains('10000-01-01T08:00:00+09:00', $error->getMessage());
    }

    #[Test]
    public function validatorRejectsAResultBeforeYear0001(): void
    {
        $verified = PipelineFixture::verified('0001-01-01 00:30:00', 'UTC', 'America/New_York');

        $error = $this->assertThrows(UnrepresentableResult::class, static fn() => (new FormatOutputStage())->process(
            $verified,
        ));

        $this->assertSame(UnrepresentableReason::YearOutOfRange, $error->reason);
    }

    #[Test]
    public function validatorRejectsAnOffsetWithSecondsInsteadOfTruncatingIt(): void
    {
        $verified = PipelineFixture::verified('1850-01-01 12:00:00', 'Europe/Berlin', 'UTC');

        $error = $this->assertThrows(UnrepresentableResult::class, static fn() => (new FormatOutputStage())->process(
            $verified,
        ));

        $this->assertSame(UnrepresentableReason::OffsetWithSeconds, $error->reason);
        $this->assertContains('3208 s', $error->getMessage());
    }
}
