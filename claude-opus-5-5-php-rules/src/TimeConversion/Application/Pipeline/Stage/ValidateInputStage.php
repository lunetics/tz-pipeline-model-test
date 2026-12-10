<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline\Stage;

use App\TimeConversion\Application\Pipeline\ConversionRequest;
use App\TimeConversion\Application\Pipeline\ValidatedRequest;
use App\TimeConversion\Domain\Enum\InputField;
use App\TimeConversion\Domain\Exception\EmptyInput;
use App\TimeConversion\Domain\Exception\InvalidInput;
use App\TimeConversion\Domain\Service\LocalDateTimeParser;
use App\TimeConversion\Domain\Service\WallClockResolver;
use App\TimeConversion\Domain\ValueObject\IanaTimeZone;

/**
 * Stufe 1 – Eingabe validieren. Die einzige Stelle, an der Rohtext in Werte überführt wird
 * (core/design Gebot 4): Zeitstempel und Zonen werden geparst, die Ortszeit wird in der Quellzone
 * nach Politik zu genau einem instant aufgelöst.
 */
final readonly class ValidateInputStage
{
    public function __construct(
        private LocalDateTimeParser $parser = new LocalDateTimeParser(),
        private WallClockResolver $resolver = new WallClockResolver(),
    ) {}

    /** @throws InvalidInput */
    public function process(ConversionRequest $request): ValidatedRequest
    {
        $this->validate($request);

        $wallClock = $this->parser->parse($request->timestamp);
        $sourceZone = IanaTimeZone::fromName($request->sourceZone);
        $targetZone = IanaTimeZone::fromName($request->targetZone);
        $resolved = $this->resolver->resolve($wallClock, $sourceZone, $request->gapPolicy, $request->overlapPolicy);

        return new ValidatedRequest($wallClock, $sourceZone, $targetZone, $resolved->moment, $resolved->resolution);
    }

    /**
     * Vorbedingung: Alle drei Felder sind belegt. Nur aus Leerraum bestehend gilt als leer;
     * Leerraum um einen Wert herum weist erst der Parser ab, er wird nirgends still entfernt.
     *
     * @throws EmptyInput
     */
    public function validate(ConversionRequest $request): void
    {
        self::requirePresent($request->timestamp, InputField::Timestamp);
        self::requirePresent($request->sourceZone, InputField::SourceZone);
        self::requirePresent($request->targetZone, InputField::TargetZone);
    }

    /** @throws EmptyInput */
    private static function requirePresent(string $value, InputField $field): void
    {
        if (trim($value) === '') {
            throw new EmptyInput($field);
        }
    }
}
