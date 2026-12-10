<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline\Exception;

use App\TimeConversion\Domain\Enum\ConversionStep;
use App\TimeConversion\Domain\Exception\TimeConversionFailed;

/** Ein korrekter Moment, den das Ausgabeformat nicht verlustfrei schreiben kann. */
final class UnrepresentableResult extends TimeConversionFailed
{
    private function __construct(
        public readonly UnrepresentableReason $reason,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function yearOutOfRange(string $role, string $moment, int $minYear, int $maxYear): self
    {
        return new self(UnrepresentableReason::YearOutOfRange, sprintf(
            '%s %s liegt außerhalb der Jahre %04d bis %04d und ist in RFC 3339 nicht darstellbar.',
            $role,
            $moment,
            $minYear,
            $maxYear,
        ));
    }

    public static function offsetWithSeconds(string $role, string $zone, int $offsetSeconds): self
    {
        return new self(UnrepresentableReason::OffsetWithSeconds, sprintf(
            '%s in %s hat den Offset %d s, keine ganzen Minuten; RFC 3339 würde ihn kürzen und einen '
            . 'anderen Moment behaupten.',
            $role,
            $zone,
            $offsetSeconds,
        ));
    }

    #[\Override]
    public function step(): ConversionStep
    {
        return ConversionStep::FormatOutput;
    }
}
