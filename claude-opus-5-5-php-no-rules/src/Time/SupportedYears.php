<?php

declare(strict_types=1);

namespace TzPipeline\Time;

use DateTimeImmutable;

/**
 * Supported year range 0001–9999 (four-digit years per ISO 8601).
 *
 * PHP itself keeps computing with year 10000+ – but the result would no
 * longer be unambiguously representable in the output format. That is why
 * input, conversion, result verification and output all check against
 * exactly this boundary.
 */
final class SupportedYears
{
    public const int MIN = 1;
    public const int MAX = 9999;

    public static function containsYear(int $year): bool
    {
        return $year >= self::MIN && $year <= self::MAX;
    }

    public static function contains(DateTimeImmutable $time): bool
    {
        return self::containsYear((int) $time->format('Y'));
    }

    public static function describe(): string
    {
        return sprintf('%04d–%04d', self::MIN, self::MAX);
    }
}
