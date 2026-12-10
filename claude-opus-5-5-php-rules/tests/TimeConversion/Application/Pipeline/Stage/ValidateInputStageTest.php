<?php

declare(strict_types=1);

namespace App\Tests\TimeConversion\Application\Pipeline\Stage;

use App\Tests\Harness\Test;
use App\Tests\Harness\TestCase;
use App\TimeConversion\Application\Pipeline\ConversionRequest;
use App\TimeConversion\Application\Pipeline\Stage\ValidateInputStage;
use App\TimeConversion\Domain\Enum\ConversionStep;
use App\TimeConversion\Domain\Enum\GapPolicy;
use App\TimeConversion\Domain\Enum\InputField;
use App\TimeConversion\Domain\Enum\WallClockResolution;
use App\TimeConversion\Domain\Exception\EmptyInput;
use App\TimeConversion\Domain\Exception\InvalidTimeZone;
use App\TimeConversion\Domain\Exception\MalformedTimestamp;
use App\TimeConversion\Domain\Exception\NonexistentLocalTime;

final class ValidateInputStageTest extends TestCase
{
    #[Test]
    public function validatorRejectsEachEmptyFieldAndNamesIt(): void
    {
        $cases = [
            [new ConversionRequest('', 'Europe/Berlin', 'UTC'), InputField::Timestamp],
            [new ConversionRequest('2026-07-15 14:00:00', '', 'UTC'), InputField::SourceZone],
            [new ConversionRequest('2026-07-15 14:00:00', 'Europe/Berlin', ''), InputField::TargetZone],
        ];
        foreach ($cases as [$request, $field]) {
            $error = $this->assertThrows(EmptyInput::class, static fn() => (new ValidateInputStage())->validate(
                $request,
            ));
            $this->assertSame($field, $error->field);
            $this->assertSame(ConversionStep::ValidateInput, $error->step());
        }
    }

    #[Test]
    public function validatorTreatsWhitespaceOnlyAsEmpty(): void
    {
        $error = $this->assertThrows(EmptyInput::class, static fn() => (new ValidateInputStage())->process(new ConversionRequest(
            " \t ",
            'Europe/Berlin',
            'UTC',
        )));

        $this->assertSame(InputField::Timestamp, $error->field);
    }

    #[Test]
    public function parsesFieldsAndResolvesTheWallClockInTheSourceZone(): void
    {
        $validated = (new ValidateInputStage())->process(new ConversionRequest(
            '2026-07-15 14:00:00',
            'Europe/Berlin',
            'America/New_York',
        ));

        $this->assertSame('2026-07-15 14:00:00', $validated->requestedWallClock->toString());
        $this->assertSame('Europe/Berlin', $validated->sourceZone->name);
        $this->assertSame('America/New_York', $validated->targetZone->name);
        $this->assertSame('2026-07-15T14:00:00+02:00', $validated->sourceMoment->format(DATE_RFC3339));
        $this->assertSame(true, $validated->sourceZone->isZoneOf($validated->sourceMoment));
        $this->assertSame(WallClockResolution::Unique, $validated->resolution);
    }

    #[Test]
    public function rejectsAMalformedTimestamp(): void
    {
        $this->assertThrows(MalformedTimestamp::class, static fn() => (new ValidateInputStage())->process(new ConversionRequest(
            '15.07.2026 14:00',
            'Europe/Berlin',
            'UTC',
        )));
    }

    #[Test]
    public function rejectsAnInvalidZoneOnEitherSide(): void
    {
        $source = $this->assertThrows(InvalidTimeZone::class, static fn() => (new ValidateInputStage())->process(new ConversionRequest(
            '2026-07-15 14:00:00',
            'Mars/Olympus',
            'UTC',
        )));
        $target = $this->assertThrows(InvalidTimeZone::class, static fn() => (new ValidateInputStage())->process(new ConversionRequest(
            '2026-07-15 14:00:00',
            'UTC',
            'Mars/Olympus',
        )));

        $this->assertSame('Mars/Olympus', $source->input);
        $this->assertSame('Mars/Olympus', $target->input);
    }

    #[Test]
    public function passesTheRequestedPoliciesToTheResolution(): void
    {
        $this->assertThrows(NonexistentLocalTime::class, static fn() => (new ValidateInputStage())->process(new ConversionRequest(
            '2026-03-29 02:30:00',
            'Europe/Berlin',
            'UTC',
        )));

        $shifted = (new ValidateInputStage())->process(
            new ConversionRequest('2026-03-29 02:30:00', 'Europe/Berlin', 'UTC', GapPolicy::ShiftForward),
        );
        $this->assertSame(WallClockResolution::ShiftedForwardOverGap, $shifted->resolution);
        $this->assertSame('2026-03-29T03:30:00+02:00', $shifted->sourceMoment->format(DATE_RFC3339));
    }
}
