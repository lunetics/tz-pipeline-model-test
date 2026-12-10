<?php

declare(strict_types=1);

namespace TimePipeline\Exception;

/**
 * Das Ausgabe-Format der letzten Stufe ist leer bzw. nicht gesetzt.
 */
final class InvalidFormatException extends PipelineException
{
    public static function empty(): self
    {
        return new self(
            'Ausgabe-Format ist leer — erwartet wurde eine nicht-leere Formatzeichenkette, z.B. "Y-m-d H:i:s T".',
        );
    }
}
