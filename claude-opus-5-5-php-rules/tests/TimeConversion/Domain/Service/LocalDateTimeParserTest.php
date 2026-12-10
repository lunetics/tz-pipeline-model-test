<?php

declare(strict_types=1);

namespace App\Tests\TimeConversion\Domain\Service;

use App\Tests\Harness\Test;
use App\Tests\Harness\TestCase;
use App\TimeConversion\Domain\Exception\MalformedTimestamp;
use App\TimeConversion\Domain\Exception\MalformedTimestampReason;
use App\TimeConversion\Domain\Service\LocalDateTimeParser;

final class LocalDateTimeParserTest extends TestCase
{
    #[Test]
    public function parsesTheDeclaredFormatIntoFields(): void
    {
        $parsed = (new LocalDateTimeParser())->parse('2026-03-29 02:30:05');

        $this->assertSame([2026, 3, 29, 2, 30, 5], [
            $parsed->year,
            $parsed->month,
            $parsed->day,
            $parsed->hour,
            $parsed->minute,
            $parsed->second,
        ]);
        $this->assertSame('2026-03-29 02:30:05', $parsed->toString());
    }

    #[Test]
    public function acceptsTheBoundariesOfTheSupportedRange(): void
    {
        $this->assertSame(
            '0001-01-01 00:00:00',
            (new LocalDateTimeParser())
                ->parse('0001-01-01 00:00:00')
                ->toString(),
        );
        $this->assertSame(
            '9999-12-31 23:59:59',
            (new LocalDateTimeParser())
                ->parse('9999-12-31 23:59:59')
                ->toString(),
        );
    }

    #[Test]
    public function acceptsLeapDayOnlyInLeapYears(): void
    {
        $this->assertSame(
            '2028-02-29 12:00:00',
            (new LocalDateTimeParser())
                ->parse('2028-02-29 12:00:00')
                ->toString(),
        );
        $this->assertReason(MalformedTimestampReason::InvalidCalendarValue, '2027-02-29 12:00:00');
    }

    #[Test]
    public function rejectsImpossibleCalendarValuesInsteadOfRollingThemOver(): void
    {
        foreach ([
            '2026-02-31 12:00:00',
            '2026-13-01 00:00:00',
            '2026-03-29 24:00:00',
            '2026-12-31 23:59:60',
            '0000-01-01 00:00:00',
        ] as $input) {
            $this->assertReason(MalformedTimestampReason::InvalidCalendarValue, $input);
        }
    }

    #[Test]
    public function rejectsEveryOtherSpelling(): void
    {
        $inputs = [
            '2026-03-29 02:30',
            '2026-3-29 02:30:00',
            '2026-03-29 2:30:00',
            '2026-03-29T02:30:00',
            ' 2026-03-29 02:30:00',
            '2026-03-29 02:30:00 ',
            '29.03.2026 02:30:00',
            'morgen früh',
            '10000-01-01 00:00:00',
        ];
        foreach ($inputs as $input) {
            $this->assertReason(MalformedTimestampReason::NotInFormat, $input);
        }
    }

    #[Test]
    public function rejectsAnOffsetOrZoneInTheTimestampItself(): void
    {
        foreach ([
            '2026-03-29 02:30:00+02:00',
            '2026-03-29 02:30:00Z',
            '2026-03-29T02:30:00+02:00',
            '2026-03-29 02:30:00 Europe/Berlin',
        ] as $input) {
            $this->assertReason(MalformedTimestampReason::CarriesOffset, $input);
        }
    }

    private function assertReason(MalformedTimestampReason $expected, string $input): void
    {
        $error = $this->assertThrows(
            MalformedTimestamp::class,
            static fn() => (new LocalDateTimeParser())->parse($input),
            $input,
        );
        $this->assertSame($expected, $error->reason, $input);
        $this->assertSame($input, $error->input, $input);
    }
}
