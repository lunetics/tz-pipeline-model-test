<?php

declare(strict_types=1);

namespace App\Tests\TimeConversion\Domain\Service\WallClockResolver;

use App\TimeConversion\Domain\Enum\GapPolicy;
use App\TimeConversion\Domain\Enum\OverlapPolicy;
use App\TimeConversion\Domain\Service\LocalDateTimeParser;
use App\TimeConversion\Domain\Service\WallClockResolver;
use App\TimeConversion\Domain\ValueObject\IanaTimeZone;
use App\TimeConversion\Domain\ValueObject\ResolvedWallClock;

/** Ruft den WallClockResolver mit Text-Eingaben auf, wie Stufe 1 es tut. */
final class ResolverFixture
{
    public static function resolve(
        string $wallClock,
        string $zone,
        GapPolicy $gap = GapPolicy::Reject,
        OverlapPolicy $overlap = OverlapPolicy::Reject,
    ): ResolvedWallClock {
        return (new WallClockResolver())->resolve(
            (new LocalDateTimeParser())->parse($wallClock),
            IanaTimeZone::fromName($zone),
            $gap,
            $overlap,
        );
    }

    public static function resolveToRfc3339(string $wallClock, string $zone): string
    {
        return self::resolve($wallClock, $zone)->moment->format(DATE_RFC3339);
    }
}
