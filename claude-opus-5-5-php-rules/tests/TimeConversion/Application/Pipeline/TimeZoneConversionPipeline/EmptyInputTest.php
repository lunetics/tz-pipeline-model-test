<?php

declare(strict_types=1);

namespace App\Tests\TimeConversion\Application\Pipeline\TimeZoneConversionPipeline;

use App\Tests\Harness\Test;
use App\Tests\Harness\TestCase;
use App\Tests\TimeConversion\Application\Pipeline\PipelineFixture;
use App\TimeConversion\Domain\Enum\ConversionStep;
use App\TimeConversion\Domain\Enum\InputField;
use App\TimeConversion\Domain\Exception\EmptyInput;

/** Required category "empty input": each field individually, whitespace only, everything empty. */
final class EmptyInputTest extends TestCase
{
    #[Test]
    public function emptyTimestampAbortsInStepOne(): void
    {
        $error = $this->assertThrows(EmptyInput::class, static fn() => PipelineFixture::run(
            '',
            'Europe/Berlin',
            'UTC',
        ));

        $this->assertSame(InputField::Timestamp, $error->field);
        $this->assertSame(ConversionStep::ValidateInput, $error->step());
        $this->assertSame('Zeitstempel ist leer.', $error->getMessage());
    }

    #[Test]
    public function emptySourceZoneAbortsInStepOne(): void
    {
        $error = $this->assertThrows(EmptyInput::class, static fn() => PipelineFixture::run(
            '2026-07-15 14:00:00',
            '',
            'UTC',
        ));

        $this->assertSame(InputField::SourceZone, $error->field);
    }

    #[Test]
    public function whitespaceOnlyTargetZoneCountsAsEmpty(): void
    {
        $error = $this->assertThrows(EmptyInput::class, static fn() => PipelineFixture::run(
            '2026-07-15 14:00:00',
            'Europe/Berlin',
            " \t\n",
        ));

        $this->assertSame(InputField::TargetZone, $error->field);
    }

    #[Test]
    public function completelyEmptyRequestNamesTheFirstField(): void
    {
        $error = $this->assertThrows(EmptyInput::class, static fn() => PipelineFixture::run('', '', ''));

        $this->assertSame(InputField::Timestamp, $error->field);
    }
}
