<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\Exception;

final class MalformedTimestamp extends InvalidInput
{
    private function __construct(
        public readonly string $input,
        public readonly MalformedTimestampReason $reason,
        string $message,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function notInFormat(string $input, string $expectedFormat): self
    {
        return new self(
            $input,
            MalformedTimestampReason::NotInFormat,
            sprintf('Zeitstempel "%s" entspricht nicht dem Format %s.', $input, $expectedFormat),
        );
    }

    public static function carriesOffset(string $input): self
    {
        return new self(
            $input,
            MalformedTimestampReason::CarriesOffset,
            sprintf(
                'Zeitstempel "%s" enthält einen Offset oder eine Zone; erwartet ist die reine Ortszeit, '
                . 'die Zone steht im Zonen-Argument.',
                $input,
            ),
        );
    }

    public static function invalidCalendarValue(string $input, string $detail): self
    {
        return new self(
            $input,
            MalformedTimestampReason::InvalidCalendarValue,
            sprintf('Zeitstempel "%s" ist kein gültiger Kalenderwert (%s).', $input, $detail),
        );
    }
}
