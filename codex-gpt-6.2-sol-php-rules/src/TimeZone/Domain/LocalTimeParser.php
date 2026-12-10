<?php

declare(strict_types=1);

namespace App\TimeZone\Domain;

use DateInterval;
use DateRangeError;
use DateTimeImmutable;
use DateTimeZone;
use LogicException;

final class LocalTimeParser
{
    private const string FORMAT = 'Y-m-d H:i:s';

    public function parse(string $localTime, DateTimeZone $sourceZone): DateTimeImmutable
    {
        if (trim($localTime) === '') {
            throw new InvalidTimeInput('Die lokale Uhrzeit fehlt.');
        }

        if (preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/', $localTime) !== 1) {
            throw new InvalidTimeInput('Erwartetes Uhrzeitformat ist JJJJ-MM-TT HH:MM:SS.');
        }

        // UTC serves here as the computation base for the time fields, before the source zone assigns them to an instant.
        $wallTime = DateTimeImmutable::createFromFormat('!' . self::FORMAT, $localTime, new DateTimeZone('UTC'));
        $errors = DateTimeImmutable::getLastErrors();
        if ($wallTime === false || $errors !== false || $wallTime->format(self::FORMAT) !== $localTime) {
            throw new InvalidTimeInput('Die lokale Uhrzeit enthält ein ungültiges Datum oder eine ungültige Uhrzeit.');
        }

        $candidates = $this->findInstants($wallTime, $sourceZone);

        return match (count($candidates)) {
            0 => throw new InvalidTimeInput('Diese lokale Uhrzeit existiert in der Quellzone nicht.'),
            1 => $candidates[0],
            default => throw new InvalidTimeInput('Diese lokale Uhrzeit kommt in der Quellzone mehrfach vor.'),
        };
    }

    /** @return list<DateTimeImmutable> */
    private function findInstants(DateTimeImmutable $wallTime, DateTimeZone $sourceZone): array
    {
        // Every possible instant lies at most one zone offset away from the computation base.
        // 48 hours per side also cover historical offsets.
        $searchRadius = new DateInterval('PT48H');
        try {
            $wallTimestamp = $wallTime->getTimestamp();
            $from = $wallTime->sub($searchRadius)->getTimestamp();
            $until = $wallTime->add($searchRadius)->getTimestamp();
        } catch (DateRangeError $error) {
            throw new InvalidTimeInput('Die lokale Uhrzeit liegt außerhalb des Zeitbereichs dieser PHP-Installation.', previous: $error);
        }

        $transitions = $sourceZone->getTransitions($from, $until);
        if ($transitions === false) {
            throw new LogicException('Die Quellzone muss eine benannte IANA-Zone sein.');
        }

        $candidates = [];
        foreach (array_unique(array_column($transitions, 'offset')) as $offset) {
            $candidate = $wallTime->setTimestamp($wallTimestamp - $offset);
            if ($sourceZone->getOffset($candidate) === $offset) {
                $candidates[] = $candidate;
            }
        }

        return $candidates;
    }
}
