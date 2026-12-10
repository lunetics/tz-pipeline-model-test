<?php

declare(strict_types=1);

namespace App\Timezone\Pipeline\Stage;

use App\Timezone\Domain\Exception\EmptyInputException;
use App\Timezone\Domain\Exception\MalformedTimestampException;
use App\Timezone\Domain\Model\Timestamp;
use App\Timezone\Domain\Model\ZoneName;

/**
 * Stage 1 — validate input: check empty input, form and calendar day,
 * fix offset interpretation and DST policy (core/time rules 3 and 7).
 *
 * DST policy for wall-clock times without offset — the choice is stated here in code
 * and pinned down by tests, not in the preset of the
 * library:
 * - Duplication (fall transition, the same wall clock time occurs twice):
 *   the earlier instance wins.
 * - Gap (spring transition, the wall clock time does not exist) and
 *   date overflow (Feb 30): shifted forward, as the platform does.
 */
final class ValidateInputStage
{
    /** Form of the input contract: YYYY-MM-DD[ T]HH:MM[:SS], optional offset. */
    private const INPUT_PATTERN = '/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?(Z|[+-]\d{2}(?::?\d{2})?)?$/D';

    /**
     * Transition sizes of modern IANA zones (30, 45, 60 and 90 minutes).
     * Older, larger transitions lie outside the valid range.
     */
    private const DST_SHIFT_SECONDS = [1800, 2700, 3600, 5400];

    public function __invoke(string $rawTimestamp, ZoneName $sourceZone): Timestamp
    {
        $input = $this->validate($rawTimestamp);
        $zone = $sourceZone->toDateTimeZone();

        try {
            $instant = new \DateTimeImmutable($rawTimestamp, $zone);
        } catch (\DateException $e) {
            // Caught narrowly via the common base (php/idioms rule 25);
            // the cause stays preserved on previous.
            throw new MalformedTimestampException($rawTimestamp, previous: $e);
        }

        if ($input['hasOffset']) {
            // An offset overrides zone A: the moment is fixed with it
            // (core/time rule 3); zone A is only the fallback.
            return Timestamp::fromDateTime($instant);
        }

        return Timestamp::fromDateTime($this->resolveWallClockTime($instant, $input['wallClock']));
    }

    /**
     * (b) Validation of the stage input: empty input and form.
     *
     * @return array{hasOffset: bool, wallClock: string}
     */
    private function validate(string $rawTimestamp): array
    {
        if (trim($rawTimestamp) === '') {
            throw new EmptyInputException('Zeitstempel');
        }

        if (!preg_match(self::INPUT_PATTERN, $rawTimestamp, $matches)) {
            throw new MalformedTimestampException(
                $rawTimestamp,
                'Erwartet wird JJJJ-MM-TT HH:MM[:SS], optional mit Offset.',
            );
        }

        $seconds = $matches[6] ?? '00';

        return [
            'hasOffset' => ($matches[7] ?? '') !== '',
            'wallClock' => $matches[1] . '-' . $matches[2] . '-' . $matches[3]
                . ' ' . $matches[4] . ':' . $matches[5] . ':' . $seconds,
        ];
    }

    /**
     * (a) Computation: resolve a wall-clock time without offset in zone A.
     */
    private function resolveWallClockTime(\DateTimeImmutable $instant, string $wallClock): \DateTimeImmutable
    {
        if ($instant->format('Y-m-d H:i:s') !== $wallClock) {
            // Gap or overflow: the platform shifted forward —
            // this shift is the declared policy.
            return $instant;
        }

        foreach (self::DST_SHIFT_SECONDS as $shiftSeconds) {
            $earlier = $instant->sub(new \DateInterval(sprintf('PT%dS', $shiftSeconds)));

            // The second occurrence of the wall clock time lies exactly one
            // transition away; computed as a duration (DateInterval), not as
            // a calendar step (php/idioms rule 23). When it hits the
            // wall-clock time, the input is duplicated — the earlier
            // instance wins.
            if ($earlier->format('Y-m-d H:i:s') === $wallClock) {
                return $earlier;
            }
        }

        return $instant;
    }
}
