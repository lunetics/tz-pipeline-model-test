<?php

declare(strict_types=1);

namespace TzPipeline\Time;

use InvalidArgumentException;
use TzPipeline\Error\ErrorCode;
use TzPipeline\Error\InputValidationException;

/**
 * Strikter Parser für "YYYY-MM-DDTHH:MM[:SS]" (Trenner "T" oder Leerzeichen).
 *
 * Bewusst kein DateTimeImmutable::__construct / strtotime: PHP akzeptiert dort
 * Freitext ("tomorrow"), korrigiert ungültige Daten still (30.02. → 01.03.)
 * und übernimmt einen Offset aus dem String – alles Formen stillen Schluckens.
 */
final class LocalDateTimeParser
{
    private const string PATTERN = '/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(?::(\d{2}))?$/D';

    /** Erkennt "…T10:00Z" bzw. "…T10:00:00+02:00", um einen gezielten Hinweis zu geben. */
    private const string WITH_OFFSET_PATTERN = '/\d{2}:\d{2}(?::\d{2})?(?:\.\d+)?(?:Z|[+-]\d{2}(?::?\d{2})?)$/D';

    /** @throws InputValidationException MALFORMED_TIMESTAMP oder INVALID_DATE_TIME */
    public function parse(string $input): LocalDateTime
    {
        if (preg_match(self::PATTERN, $input, $m) !== 1) {
            throw new InputValidationException(
                ErrorCode::MalformedTimestamp,
                sprintf('Zeitstempel "%s" entspricht nicht dem Format YYYY-MM-DDTHH:MM[:SS].%s', $input, $this->hintFor($input)),
            );
        }

        try {
            return new LocalDateTime(
                (int) $m[1],
                (int) $m[2],
                (int) $m[3],
                (int) $m[4],
                (int) $m[5],
                isset($m[6]) ? (int) $m[6] : 0,
            );
        } catch (InvalidArgumentException $e) {
            throw new InputValidationException(
                ErrorCode::InvalidDateTime,
                sprintf('Zeitstempel "%s" ist kein gültiger Zeitpunkt: %s', $input, $e->getMessage()),
                $e,
            );
        }
    }

    private function hintFor(string $input): string
    {
        if (preg_match(self::WITH_OFFSET_PATTERN, $input) === 1) {
            return ' Ein Offset bzw. "Z" ist nicht erlaubt – die Quellzone wird separat angegeben.';
        }
        if (trim($input) !== $input) {
            return ' Führende/abschließende Leerzeichen sind nicht erlaubt.';
        }

        return '';
    }
}
