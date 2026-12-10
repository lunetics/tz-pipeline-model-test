<?php

declare(strict_types=1);

namespace App\Tests\TimeConversion\Domain\ValueObject;

use App\Tests\Harness\Test;
use App\Tests\Harness\TestCase;
use App\TimeConversion\Domain\Exception\InvalidTimeZone;
use App\TimeConversion\Domain\Exception\InvalidTimeZoneReason;
use App\TimeConversion\Domain\ValueObject\IanaTimeZone;

final class IanaTimeZoneTest extends TestCase
{
    #[Test]
    public function acceptsCanonicalIanaNames(): void
    {
        foreach (['Europe/Berlin', 'America/Argentina/Buenos_Aires', 'UTC', 'Pacific/Kiritimati'] as $name) {
            $this->assertSame($name, IanaTimeZone::fromName($name)->name);
        }
    }

    #[Test]
    public function rejectsUnknownNamesAndKeepsTheCause(): void
    {
        foreach (['Mars/Olympus', 'Europe/Atlantis', ''] as $name) {
            $error = $this->assertReason(InvalidTimeZoneReason::Unknown, $name);
            $this->assertSame(true, $error->getPrevious() instanceof \DateInvalidTimeZoneException, $name);
        }
    }

    #[Test]
    public function rejectsFixedOffsetsBecauseTheyHaveNoRules(): void
    {
        foreach (['+02:00', '-05:00', '+0530', 'GMT+2'] as $name) {
            $this->assertReason(InvalidTimeZoneReason::OffsetIsNotAZone, $name);
        }
    }

    #[Test]
    public function rejectsAbbreviations(): void
    {
        foreach (['CEST', 'EST', 'Z'] as $name) {
            $this->assertReason(InvalidTimeZoneReason::AbbreviationIsNotAZone, $name);
        }
    }

    #[Test]
    public function rejectsOtherSpellingsOfCanonicalNamesWithSuggestion(): void
    {
        $cases = [
            'europe/berlin' => 'Europe/Berlin',
            ' Europe/Berlin' => 'Europe/Berlin',
            'utc' => 'UTC',
            'ASIA/TOKYO' => 'Asia/Tokyo',
        ];
        foreach ($cases as $input => $suggestion) {
            $error = $this->assertReason(InvalidTimeZoneReason::NonCanonicalSpelling, $input);
            $this->assertSame($suggestion, $error->suggestion, $input);
        }
    }

    #[Test]
    public function distinguishesTheZoneFromAFixedOffsetOfEqualValue(): void
    {
        $berlin = IanaTimeZone::fromName('Europe/Berlin');

        $this->assertSame(true, $berlin->isZoneOf($berlin->momentAt(1_784_116_800)));
        $this->assertSame(false, $berlin->isZoneOf(new \DateTimeImmutable('2026-07-15T14:00:00+02:00')));
    }

    #[Test]
    public function offsetPeriodsStartAtTheRequestedInstantAndFollowTransitions(): void
    {
        $periods = IanaTimeZone::fromName('Europe/Berlin')->offsetPeriodsBetween(1_774_656_000, 1_774_828_800);

        $this->assertSame(
            [['start' => 1_774_656_000, 'offset' => 3600], ['start' => 1_774_746_000, 'offset' => 7200]],
            $periods,
        );
    }

    private function assertReason(InvalidTimeZoneReason $expected, string $input): InvalidTimeZone
    {
        $error = $this->assertThrows(InvalidTimeZone::class, static fn() => IanaTimeZone::fromName($input), $input);
        $this->assertSame($expected, $error->reason, $input);

        return $error;
    }
}
