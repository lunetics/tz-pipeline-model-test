<?php

declare(strict_types=1);

namespace App\Tests\TimeConversion\Domain\ValueObject;

use App\Tests\Harness\Test;
use App\Tests\Harness\TestCase;
use App\TimeConversion\Domain\ValueObject\LocalDateTime;

final class LocalDateTimeTest extends TestCase
{
    #[Test]
    public function constructionFromPartsRejectsEveryInvalidPart(): void
    {
        $invalid = [
            'Jahr 0' => [0, 1, 1, 0, 0, 0],
            'Jahr 10000' => [10_000, 1, 1, 0, 0, 0],
            '30. Februar' => [2026, 2, 30, 0, 0, 0],
            'Monat 13' => [2026, 13, 1, 0, 0, 0],
            'Stunde 24' => [2026, 1, 1, 24, 0, 0],
            'Minute 60' => [2026, 1, 1, 0, 60, 0],
            'Sekunde 60' => [2026, 1, 1, 0, 0, 60],
            'negative Sekunde' => [2026, 1, 1, 0, 0, -1],
        ];
        foreach ($invalid as $case => $parts) {
            $this->assertThrows(\InvalidArgumentException::class, static fn() => LocalDateTime::of(...$parts), $case);
        }
    }

    #[Test]
    public function readsTheWallClockAMomentShowsInItsOwnZone(): void
    {
        $moment = new \DateTimeImmutable('2026-10-25T02:30:00+01:00');

        $this->assertSame('2026-10-25 02:30:00', LocalDateTime::ofMoment($moment)->toString());
        $this->assertSame(
            '2026-10-25 01:30:00',
            LocalDateTime::ofMoment($moment->setTimezone(new \DateTimeZone('UTC')))->toString(),
        );
    }

    #[Test]
    public function wallClockSecondsRoundTripAcrossTheWholeSupportedRange(): void
    {
        foreach ([
            LocalDateTime::of(1, 1, 1, 0, 0, 0),
            LocalDateTime::of(1969, 12, 31, 23, 59, 59),
            LocalDateTime::of(9999, 12, 31, 23, 59, 59),
        ] as $wallClock) {
            $roundTripped = LocalDateTime::fromWallClockSeconds($wallClock->wallClockSeconds());
            $this->assertSame($wallClock->toString(), $roundTripped->toString());
        }
        $this->assertSame(0, LocalDateTime::of(1970, 1, 1, 0, 0, 0)->wallClockSeconds());
        $this->assertSame(-1, LocalDateTime::of(1969, 12, 31, 23, 59, 59)->wallClockSeconds());
    }

    #[Test]
    public function comparesByCalendarPosition(): void
    {
        $earlier = LocalDateTime::of(2026, 3, 29, 2, 30, 0);
        $later = LocalDateTime::of(2026, 3, 29, 3, 30, 0);

        $this->assertSame(true, $later->isAfter($earlier));
        $this->assertSame(false, $earlier->isAfter($later));
        $this->assertSame(false, $earlier->isAfter(LocalDateTime::of(2026, 3, 29, 2, 30, 0)));
        $this->assertSame(true, $earlier->equals(LocalDateTime::of(2026, 3, 29, 2, 30, 0)));
        $this->assertSame(false, $earlier->equals($later));
    }
}
