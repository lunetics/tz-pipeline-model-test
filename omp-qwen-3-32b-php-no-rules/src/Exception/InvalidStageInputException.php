<?php

declare(strict_types=1);

namespace TimePipeline\Exception;

/**
 * Eine Stufe hat einen Eingabetyp erhalten, den sie nicht erwartet
 * (z.B. ein String statt des Value-Objects der Vor-Stufe).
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
