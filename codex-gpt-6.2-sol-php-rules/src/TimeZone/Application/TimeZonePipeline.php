<?php

declare(strict_types=1);

namespace App\TimeZone\Application;

use App\TimeZone\Domain\InvalidTimeInput;
use App\TimeZone\Domain\LocalTimeParser;
use DateException;
use DateTimeImmutable;
use DateTimeZone;
use LogicException;

final class TimeZonePipeline
{
    public function run(string $localTime, string $sourceZone, string $targetZone): string
    {
        $instant = $this->readInput($localTime, $sourceZone);
        $converted = $this->convertToTarget($instant, $targetZone);
        $verified = $this->verifyResult($instant, $converted, $targetZone);

        return $this->formatResult($verified);
    }

    private function readInput(string $localTime, string $sourceZone): DateTimeImmutable
    {
        $zone = $this->readZone($sourceZone, 'Quellzone');

        return (new LocalTimeParser())->parse($localTime, $zone);
    }

    private function convertToTarget(DateTimeImmutable $instant, string $targetZone): DateTimeImmutable
    {
        $zone = $this->readZone($targetZone, 'Zielzone');

        return $instant->setTimezone($zone);
    }

    private function verifyResult(
        DateTimeImmutable $instant,
        DateTimeImmutable $converted,
        string $targetZone,
    ): DateTimeImmutable {
        if (($converted <=> $instant) !== 0 || $converted->format('e') !== $targetZone) {
            throw new LogicException('Die Umrechnung muss den Zeitpunkt erhalten und die Zielzone verwenden.');
        }

        return $converted;
    }

    private function formatResult(DateTimeImmutable $verified): string
    {
        if ($verified->format('u') !== '000000') {
            throw new LogicException('Die Ausgabe setzt einen Zeitpunkt mit ganzen Sekunden voraus.');
        }

        $offset = $verified->format('P');
        $offsetSeconds = abs($verified->getOffset()) % 60;
        if ($offsetSeconds !== 0) {
            $offset .= sprintf(':%02d', $offsetSeconds);
        }

        return sprintf('%s %s [%s]', $verified->format('Y-m-d H:i:s'), $offset, $verified->format('e'));
    }

    private function readZone(string $identifier, string $role): DateTimeZone
    {
        $message = "Ungültige $role. Erwartet wird ein IANA-Zonenname wie Europe/Berlin.";
        if (!in_array($identifier, DateTimeZone::listIdentifiers(), true)) {
            throw new InvalidTimeInput($message);
        }

        try {
            return new DateTimeZone($identifier);
        } catch (DateException $error) {
            throw new InvalidTimeInput($message, previous: $error);
        }
    }
}
