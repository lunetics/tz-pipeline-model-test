<?php

declare(strict_types=1);

namespace TimezonePipeline;

use DateRangeError;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

abstract class PipelineException extends RuntimeException
{
}

final class InputValidationException extends PipelineException
{
}

final class ConversionException extends PipelineException
{
}

final class ResultValidationException extends PipelineException
{
}

final class OutputValidationException extends PipelineException
{
}

final readonly class ValidatedInput
{
    public function __construct(
        public DateTimeImmutable $sourceTime,
        public DateTimeZone $targetZone,
    ) {
    }
}

final readonly class ConversionResult
{
    public function __construct(
        public ValidatedInput $input,
        public DateTimeImmutable $targetTime,
    ) {
    }
}

final class ValidateInput
{
    private const LOCAL_FORMAT = 'Y-m-d H:i:s';
    private const TRANSITION_WINDOW_SECONDS = 2 * 24 * 60 * 60;

    public function apply(string $localTime, string $sourceZone, string $targetZone): ValidatedInput
    {
        $wallTime = $this->parseWallTime($localTime);
        $source = $this->parseZone($sourceZone, 'Quellzone');
        $target = $this->parseZone($targetZone, 'Zielzone');

        return new ValidatedInput($this->resolveLocalTime($wallTime, $source), $target);
    }

    private function parseWallTime(string $localTime): DateTimeImmutable
    {
        if (trim($localTime) === '') {
            throw new InputValidationException('Der lokale Zeitstempel ist leer.');
        }

        if (preg_match('/\A(?!0000)[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/', $localTime) !== 1) {
            throw new InputValidationException('Erwartet wird YYYY-MM-DD HH:MM:SS mit einem Jahr von 0001 bis 9999.');
        }

        // UTC dient hier als Rechenbasis für die Uhrzeit ohne Zonenbezug.
        $wallTime = DateTimeImmutable::createFromFormat(
            '!' . self::LOCAL_FORMAT,
            $localTime,
            new DateTimeZone('UTC'),
        );

        if ($wallTime === false || $wallTime->format(self::LOCAL_FORMAT) !== $localTime) {
            throw new InputValidationException('Der lokale Zeitstempel enthält ein ungültiges Datum oder eine ungültige Uhrzeit.');
        }

        return $wallTime;
    }

    private function parseZone(string $name, string $label): DateTimeZone
    {
        if (!in_array($name, DateTimeZone::listIdentifiers(), true)) {
            throw new InputValidationException("Ungültige {$label}. Erwartet wird eine unterstützte IANA-Zeitzonenkennung.");
        }

        return new DateTimeZone($name);
    }

    private function resolveLocalTime(DateTimeImmutable $wallTime, DateTimeZone $source): DateTimeImmutable
    {
        try {
            $wallTimestamp = $wallTime->getTimestamp();
        } catch (DateRangeError $error) {
            throw new InputValidationException('Der Zeitpunkt liegt außerhalb des Zeitstempelbereichs dieser PHP-Installation.', 0, $error);
        }

        $window = self::TRANSITION_WINDOW_SECONDS;
        if ($wallTimestamp < PHP_INT_MIN + $window || $wallTimestamp > PHP_INT_MAX - $window) {
            throw new InputValidationException('Für diesen Zeitpunkt lässt sich das Übergangsfenster nicht darstellen.');
        }

        $transitions = $source->getTransitions($wallTimestamp - $window, $wallTimestamp + $window);
        if ($transitions === false) {
            throw new InputValidationException('Die Quellzone liefert keine Informationen über UTC-Offsets.');
        }

        // Jeder mögliche UTC-Zeitpunkt ergibt sich aus der Ortszeit abzüglich eines möglichen Offsets.
        $matches = [];
        foreach (array_unique(array_column($transitions, 'offset')) as $offset) {
            $candidate = $wallTime->setTimestamp($wallTimestamp - $offset)->setTimezone($source);
            if ($candidate->format(self::LOCAL_FORMAT) === $wallTime->format(self::LOCAL_FORMAT)) {
                $matches[] = $candidate;
            }
        }

        return match (count($matches)) {
            0 => throw new InputValidationException('Die Ortszeit existiert in der Quellzone nicht.'),
            1 => $matches[0],
            default => throw new InputValidationException('Die Ortszeit ist in der Quellzone mehrdeutig.'),
        };
    }
}

final class ConvertTimezone
{
    public function apply(ValidatedInput $input): ConversionResult
    {
        if ($input->sourceTime->format('u') !== '000000') {
            throw new ConversionException('Die Quellzeit muss sekundengenau sein.');
        }

        return new ConversionResult($input, $input->sourceTime->setTimezone($input->targetZone));
    }
}

final class VerifyResult
{
    public function apply(ConversionResult $result): DateTimeImmutable
    {
        $targetTime = $result->targetTime;
        if ($targetTime->getTimezone()->getName() !== $result->input->targetZone->getName()) {
            throw new ResultValidationException('Die Ergebniszone stimmt nicht mit der gewünschten Zielzone überein.');
        }

        if ($targetTime->format('U.u') !== $result->input->sourceTime->format('U.u')) {
            throw new ResultValidationException('Der absolute Zeitpunkt hat sich bei der Umrechnung geändert.');
        }

        return $targetTime;
    }
}

final class FormatOutput
{
    public function apply(DateTimeImmutable $targetTime): string
    {
        $year = (int) $targetTime->format('Y');
        if ($year < 1 || $year > 9999) {
            throw new OutputValidationException('Das Jahr der Zielzeit muss zwischen 0001 und 9999 liegen.');
        }

        if ($targetTime->format('u') !== '000000') {
            throw new OutputValidationException('Die Zielzeit muss sekundengenau sein.');
        }

        // Historische Zonenregeln können UTC-Offsets mit Sekunden enthalten.
        $offset = $targetTime->getOffset();
        $seconds = abs($offset);
        $formattedOffset = sprintf(
            '%s%02d:%02d',
            $offset < 0 ? '-' : '+',
            intdiv($seconds, 3600),
            intdiv($seconds % 3600, 60),
        );

        if ($seconds % 60 !== 0) {
            $formattedOffset .= sprintf(':%02d', $seconds % 60);
        }

        return $targetTime->format('Y-m-d H:i:s') . " {$formattedOffset} [" . $targetTime->format('e') . ']';
    }
}

final class Pipeline
{
    public function run(string $localTime, string $sourceZone, string $targetZone): string
    {
        $input = (new ValidateInput())->apply($localTime, $sourceZone, $targetZone);
        $result = (new ConvertTimezone())->apply($input);
        $targetTime = (new VerifyResult())->apply($result);

        return (new FormatOutput())->apply($targetTime);
    }
}
