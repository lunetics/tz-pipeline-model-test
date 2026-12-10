<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\Exception;

final class InvalidTimeZone extends InvalidInput
{
    private function __construct(
        public readonly string $input,
        public readonly InvalidTimeZoneReason $reason,
        public readonly ?string $suggestion,
        string $message,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function unknown(string $input, ?\DateInvalidTimeZoneException $previous = null): self
    {
        return new self(
            $input,
            InvalidTimeZoneReason::Unknown,
            null,
            sprintf('Zeitzone "%s" ist unbekannt; erwartet ist ein IANA-Name wie "Europe/Berlin".', $input),
            $previous,
        );
    }

    public static function offsetIsNotAZone(string $input): self
    {
        return new self(
            $input,
            InvalidTimeZoneReason::OffsetIsNotAZone,
            null,
            sprintf('Zeitzone "%s" ist ein fester Offset ohne Umstellungsregeln; erwartet ist ein IANA-Name.', $input),
        );
    }

    public static function abbreviationIsNotAZone(string $input): self
    {
        return new self(
            $input,
            InvalidTimeZoneReason::AbbreviationIsNotAZone,
            null,
            sprintf(
                'Zeitzone "%s" ist eine Abkürzung für einen Offset, keine Zone; erwartet ist ein IANA-Name.',
                $input,
            ),
        );
    }

    public static function nonCanonicalSpelling(string $input, string $suggestion): self
    {
        return new self(
            $input,
            InvalidTimeZoneReason::NonCanonicalSpelling,
            $suggestion,
            sprintf('Zeitzone "%s" ist nicht exakt geschrieben; gemeint ist vermutlich "%s".', $input, $suggestion),
        );
    }
}
