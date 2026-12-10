<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\Service;

use App\TimeConversion\Domain\Exception\MalformedTimestamp;
use App\TimeConversion\Domain\ValueObject\IanaTimeZone;
use App\TimeConversion\Domain\ValueObject\LocalDateTime;

/**
 * Reads exactly one spelling of a wall-clock time, YYYY-MM-DD HH:MM:SS; every deviation is
 * rejected, nothing is bent into shape. Platform instead of regex (core/design rule 3): createFromFormat
 * reads the fields, the checks afterwards close off its leniency.
 */
final readonly class LocalDateTimeParser
{
    /** PHP format characters of the single accepted spelling. */
    private const string FORMAT = 'Y-m-d H:i:s';

    /** The same spelling for humans, in error messages. */
    private const string FORMAT_DESCRIPTION = 'YYYY-MM-DD HH:MM:SS';

    /** @throws MalformedTimestamp */
    public function parse(string $input): LocalDateTime
    {
        $fields = \DateTimeImmutable::createFromFormat('!' . self::FORMAT, $input, self::fieldCarrierZone());
        $problems = \DateTimeImmutable::getLastErrors();

        if ($fields === false || $problems !== false && $problems['error_count'] > 0) {
            throw self::carriesOffset($input)
                ? MalformedTimestamp::carriesOffset($input)
                : MalformedTimestamp::notInFormat($input, self::FORMAT_DESCRIPTION);
        }
        // Impossible values (2026-02-31, 24:00:00) would otherwise be rolled silently by
        // createFromFormat into the next month or day.
        if ($problems !== false && $problems['warning_count'] > 0) {
            throw MalformedTimestamp::invalidCalendarValue($input, implode(', ', $problems['warnings']));
        }
        // createFromFormat also accepts "2026-3-9 1:02:03"; only the exact reformatting proves the format.
        if ($fields->format(self::FORMAT) !== $input) {
            throw MalformedTimestamp::notInFormat($input, self::FORMAT_DESCRIPTION);
        }
        if ((int) $fields->format('Y') < LocalDateTime::MIN_YEAR) {
            throw MalformedTimestamp::invalidCalendarValue($input, sprintf('Jahr vor %04d', LocalDateTime::MIN_YEAR));
        }

        return LocalDateTime::ofMoment($fields);
    }

    /** An offset or a zone in the text; date_parse recognizes both without interpreting the value. */
    private static function carriesOffset(string $input): bool
    {
        $parsed = date_parse($input);

        return $parsed['error_count'] === 0 && $parsed['is_localtime'] === true;
    }

    /**
     * Zone in which createFromFormat only deposits the calendar fields: UTC has no transition, so no
     * wall clock is lost while parsing and none is doubled. The value never leaves this class as an instant.
     */
    private static function fieldCarrierZone(): \DateTimeZone
    {
        return IanaTimeZone::utc()->toDateTimeZone();
    }
}
