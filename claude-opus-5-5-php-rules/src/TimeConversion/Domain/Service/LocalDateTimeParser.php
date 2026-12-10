<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\Service;

use App\TimeConversion\Domain\Exception\MalformedTimestamp;
use App\TimeConversion\Domain\ValueObject\IanaTimeZone;
use App\TimeConversion\Domain\ValueObject\LocalDateTime;

/**
 * Liest genau eine Schreibweise einer wall-clock time, YYYY-MM-DD HH:MM:SS; jede Abweichung wird
 * abgewiesen, nichts wird zurechtgebogen. Plattform statt Regex (core/design Gebot 3): createFromFormat
 * liest die Felder, die Prüfungen danach schließen dessen Nachsicht aus.
 */
final readonly class LocalDateTimeParser
{
    /** PHP-Formatzeichen der einzigen angenommenen Schreibweise. */
    private const string FORMAT = 'Y-m-d H:i:s';

    /** Dieselbe Schreibweise für Menschen, in Fehlermeldungen. */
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
        // Unmögliche Werte (2026-02-31, 24:00:00) rollt createFromFormat sonst still in den Folgemonat oder -tag.
        if ($problems !== false && $problems['warning_count'] > 0) {
            throw MalformedTimestamp::invalidCalendarValue($input, implode(', ', $problems['warnings']));
        }
        // createFromFormat nimmt auch "2026-3-9 1:02:03" an; erst die exakte Rückformatierung belegt das Format.
        if ($fields->format(self::FORMAT) !== $input) {
            throw MalformedTimestamp::notInFormat($input, self::FORMAT_DESCRIPTION);
        }
        if ((int) $fields->format('Y') < LocalDateTime::MIN_YEAR) {
            throw MalformedTimestamp::invalidCalendarValue($input, sprintf('Jahr vor %04d', LocalDateTime::MIN_YEAR));
        }

        return LocalDateTime::ofMoment($fields);
    }

    /** Ein Offset oder eine Zone im Text; date_parse erkennt beides, ohne den Wert zu deuten. */
    private static function carriesOffset(string $input): bool
    {
        $parsed = date_parse($input);

        return $parsed['error_count'] === 0 && $parsed['is_localtime'] === true;
    }

    /**
     * Zone, in der createFromFormat nur die Kalenderfelder ablegt: UTC hat keine Umstellung, also fällt
     * beim Parsen keine Ortszeit weg und keine wird doppelt. Der Wert verlässt diese Klasse nie als instant.
     */
    private static function fieldCarrierZone(): \DateTimeZone
    {
        return IanaTimeZone::utc()->toDateTimeZone();
    }
}
