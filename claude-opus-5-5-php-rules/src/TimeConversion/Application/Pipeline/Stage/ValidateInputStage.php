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
 * Stage 1 – validate input. The only place where raw text is turned into values
 * (core/design rule 4): timestamp and zones are parsed, the wall clock is resolved to exactly
 * one instant in the source zone according to policy.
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
     * Precondition: all three fields are filled. Consisting only of whitespace counts as empty;
     * whitespace around a value is rejected only by the parser, it is never silently removed.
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
