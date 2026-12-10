<?php

declare(strict_types=1);

namespace App\Tests\TimeConversion\Application\Pipeline\TimeZoneConversionPipeline;

use App\Tests\Harness\Test;
use App\Tests\Harness\TestCase;
use App\Tests\TimeConversion\Application\Pipeline\PipelineFixture;
use App\TimeConversion\Domain\Enum\ConversionStep;
use App\TimeConversion\Domain\Exception\InvalidTimeZone;
use App\TimeConversion\Domain\Exception\InvalidTimeZoneReason;

/** Required category "invalid time zone". */
final class InvalidTimeZoneTest extends TestCase
{
    #[Test]
    public function unknownSourceZoneAbortsInStepOne(): void
    {
        $error = $this->assertThrows(InvalidTimeZone::class, static fn() => PipelineFixture::run(
            '2026-07-15 14:00:00',
            'Mars/Olympus',
            'UTC',
        ));

        $this->assertSame(InvalidTimeZoneReason::Unknown, $error->reason);
        $this->assertSame('Mars/Olympus', $error->input);
        $this->assertSame(ConversionStep::ValidateInput, $error->step());
    }

    #[Test]
    public function unknownTargetZoneAbortsInStepOne(): void
    {
        $error = $this->assertThrows(InvalidTimeZone::class, static fn() => PipelineFixture::run(
            '2026-07-15 14:00:00',
            'Europe/Berlin',
            'Europe/Atlantis',
        ));

        $this->assertSame(InvalidTimeZoneReason::Unknown, $error->reason);
        $this->assertSame('Europe/Atlantis', $error->input);
    }

    #[Test]
    public function offsetAsZoneIsRejectedBecauseItHasNoRules(): void
    {
        $error = $this->assertThrows(InvalidTimeZone::class, static fn() => PipelineFixture::run(
            '2026-07-15 14:00:00',
            'Europe/Berlin',
            '+02:00',
        ));

        $this->assertSame(InvalidTimeZoneReason::OffsetIsNotAZone, $error->reason);
    }

    #[Test]
    public function abbreviationAsZoneIsRejected(): void
    {
        $error = $this->assertThrows(InvalidTimeZone::class, static fn() => PipelineFixture::run(
            '2026-07-15 14:00:00',
            'CEST',
            'UTC',
        ));

        $this->assertSame(InvalidTimeZoneReason::AbbreviationIsNotAZone, $error->reason);
    }

    #[Test]
    public function wrongCaseIsRejectedWithTheCanonicalSpelling(): void
    {
        $error = $this->assertThrows(InvalidTimeZone::class, static fn() => PipelineFixture::run(
            '2026-07-15 14:00:00',
            'europe/berlin',
            'UTC',
        ));

        $this->assertSame(InvalidTimeZoneReason::NonCanonicalSpelling, $error->reason);
        $this->assertSame('Europe/Berlin', $error->suggestion);
    }
}
