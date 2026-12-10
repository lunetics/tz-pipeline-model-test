<?php

declare(strict_types=1);

namespace TimePipeline\Exception;

/**
 * A stage received an input type it does not expect
 * (e.g. a string instead of the previous stage's value object).
 */
final class InvalidStageInputException extends PipelineException
{
    public static function forStage(string $stageName, string $expectedType, mixed $received): self
    {
        return new self(sprintf(
            'Stufe "%s" erwartet %s, erhalten %s.',
            $stageName,
            $expectedType,
            get_debug_type($received),
        ));
    }
}
