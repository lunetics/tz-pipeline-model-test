<?php

declare(strict_types=1);

namespace TzPipeline\Time;

use InvalidArgumentException;
use TzPipeline\Error\ErrorCode;
use TzPipeline\Error\InputValidationException;

/**
 * Strict parser for "YYYY-MM-DDTHH:MM[:SS]" (separator "T" or space).
 *
 * Deliberately not DateTimeImmutable::__construct / strtotime: PHP accepts
 * free text ("tomorrow") there, silently corrects invalid dates (30.02. → 01.03.)
 * and takes an offset from the string – all forms of silent swallowing.
 */
final class LocalDateTimeParser
{
    private const string PATTERN = '/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(?::(\d{2}))?$/D';

    /** Recognises "…T10:00Z" resp. "…T10:00:00+02:00" in order to give a targeted hint. */
    private const string WITH_OFFSET_PATTERN = '/\d{2}:\d{2}(?::\d{2})?(?:\.\d+)?(?:Z|[+-]\d{2}(?::?\d{2})?)$/D';

    /** @throws InputValidationException MALFORMED_TIMESTAMP or INVALID_DATE_TIME */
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
