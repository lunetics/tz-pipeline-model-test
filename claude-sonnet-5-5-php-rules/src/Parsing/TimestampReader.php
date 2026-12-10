<?php

declare(strict_types=1);

namespace App\Timezone\Parsing;

use App\Timezone\Exception\MalformedTimestampException;
use App\Timezone\Exception\OffsetMismatchException;
use App\Timezone\Value\ZoneId;

/**
 * Liest einen Zeitstempel-String in einen instant in der Quellzone.
 * Politik (core/time Gebot 3): Mit Offset/Z → der Offset muss zur Quellzone passen.
 * Ohne Offset → ausdrücklich in der benannten Quellzone gedeutet, nie in der Prozesszone.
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
        // '!' setzt alle Felder zurück; unmögliche Daten (31. Februar) kommen nur als Warnung (php/stack).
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
