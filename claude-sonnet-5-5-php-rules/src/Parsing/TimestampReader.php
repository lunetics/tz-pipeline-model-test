<?php

declare(strict_types=1);

namespace App\Timezone\Parsing;

use App\Timezone\Exception\MalformedTimestampException;
use App\Timezone\Exception\OffsetMismatchException;
use App\Timezone\Value\ZoneId;

/**
 * Reads a timestamp string into an instant in the source zone.
 * Policy (core/time rule 3): with offset/Z → the offset must fit the source zone.
 * Without offset → explicitly interpreted in the named source zone, never in the process zone.
 */
final class TimestampReader
{
    private const string OFFSET_FORMAT = 'Y-m-d\TH:i:sp';

    /** @var list<string> */
    private const array LOCAL_FORMATS = ['Y-m-d\TH:i:s', 'Y-m-d H:i:s'];

    public function __construct(private readonly WallClockResolver $resolver = new WallClockResolver())
    {
    }

    public function read(string $timestamp, ZoneId $sourceZone): \DateTimeImmutable
    {
        $withOffset = $this->parse(self::OFFSET_FORMAT, $timestamp, null);
        if ($withOffset !== null) {
            $inZone = $withOffset->setTimezone($sourceZone->toDateTimeZone());
            if ($inZone->getOffset() !== $withOffset->getOffset()) {
                throw new OffsetMismatchException($timestamp, $sourceZone->name);
            }

            return $inZone;
        }

        foreach (self::LOCAL_FORMATS as $format) {
            $wallClock = $this->parse($format, $timestamp, new \DateTimeZone('UTC'));
            if ($wallClock !== null) {
                return $this->resolver->resolve($wallClock->getTimestamp(), $sourceZone, $timestamp);
            }
        }

        throw new MalformedTimestampException($timestamp);
    }

    private function parse(string $format, string $input, ?\DateTimeZone $zone): ?\DateTimeImmutable
    {
        // '!' resets all fields; impossible dates (February 31) come only as a warning (php/stack).
        $parsed = \DateTimeImmutable::createFromFormat('!' . $format, $input, $zone);
        if ($parsed === false) {
            return null;
        }
        $errors = \DateTimeImmutable::getLastErrors();
        if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
            return null;
        }

        return $parsed;
    }
}
