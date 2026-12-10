<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline\Stage;

use App\TimeConversion\Application\Pipeline\Exception\UnrepresentableResult;
use App\TimeConversion\Application\Pipeline\FormattedConversion;
use App\TimeConversion\Application\Pipeline\VerifiedConversion;
use App\TimeConversion\Domain\ValueObject\IanaTimeZone;
use App\TimeConversion\Domain\ValueObject\LocalDateTime;

/**
 * Stufe 4 – Ausgabe formatieren. Schreibt jede Ortszeit als RFC 9557 (Offset plus Zonenname) und den
 * instant als RFC 3339 in UTC mit "Z" (core/time Gebot 3). Ausgeben auf einen Kanal ist Sache des Rands.
 */
final readonly class FormatOutputStage
{
    private const string RFC3339_WITH_OFFSET = 'Y-m-d\TH:i:sP';
    private const string RFC3339_UTC = 'Y-m-d\TH:i:s\Z';

    /** @throws UnrepresentableResult */
    public function process(VerifiedConversion $input): FormattedConversion
    {
        $this->validate($input);

        $validated = $input->converted->validated;

        return new FormattedConversion(
            requestedWallClock: $validated->requestedWallClock->toString(),
            source: self::rfc9557($validated->sourceMoment, $validated->sourceZone),
            target: self::rfc9557($input->converted->targetMoment, $validated->targetZone),
            instantUtc: IanaTimeZone::utc()->convert($validated->sourceMoment)->format(self::RFC3339_UTC),
            calendarDayShift: $input->calendarDayShift,
            offsetDifferenceSeconds: $input->offsetDifferenceSeconds,
            resolution: $validated->resolution,
        );
    }

    /**
     * Vorbedingung: Quelle und Ziel sind in RFC 3339 verlustfrei schreibbar – vierstelliges Jahr im
     * unterstützten Bereich und ein Offset in ganzen Minuten.
     *
     * @throws UnrepresentableResult
     */
    public function validate(VerifiedConversion $input): void
    {
        $validated = $input->converted->validated;
        self::requireRepresentable('Quelle', $validated->sourceMoment, $validated->sourceZone);
        self::requireRepresentable('Ziel', $input->converted->targetMoment, $validated->targetZone);
    }

    /** @throws UnrepresentableResult */
    private static function requireRepresentable(string $role, \DateTimeImmutable $moment, IanaTimeZone $zone): void
    {
        $year = (int) $moment->format('Y');
        if ($year < LocalDateTime::MIN_YEAR || $year > LocalDateTime::MAX_YEAR) {
            throw UnrepresentableResult::yearOutOfRange(
                $role,
                $moment->format(self::RFC3339_WITH_OFFSET),
                LocalDateTime::MIN_YEAR,
                LocalDateTime::MAX_YEAR,
            );
        }
        if (($moment->getOffset() % 60) !== 0) {
            throw UnrepresentableResult::offsetWithSeconds($role, $zone->name, $moment->getOffset());
        }
    }

    private static function rfc9557(\DateTimeImmutable $moment, IanaTimeZone $zone): string
    {
        return sprintf('%s[%s]', $moment->format(self::RFC3339_WITH_OFFSET), $zone->name);
    }
}
